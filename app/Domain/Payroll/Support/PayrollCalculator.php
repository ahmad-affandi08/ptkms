<?php

namespace App\Domain\Payroll\Support;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Support\Recap;
use App\Domain\Hr\Support\Workdays;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Menghitung seluruh slip satu periode gaji dari data kompensasi, absensi, lembur, dan penyesuaian.
 * Aturan pajak ada di Pph21, iuran di Bpjs, THR di Thr; di sini hanya merangkainya. Semua angka rupiah bulat.
 */
final class PayrollCalculator
{
    /** Hitung (atau hitung ulang) slip semua karyawan yang berhak pada periode ini. */
    public static function calculate(PayrollRun $run): PayrollRun
    {
        if (! $run->isEditable()) {
            throw new DomainException('Periode yang sudah disetujui tidak bisa dihitung ulang.');
        }

        $s = PayrollSettings::all();
        $from = CarbonImmutable::create($run->year, $run->month, 1)->startOfDay();
        $to = $from->endOfMonth();
        $employees = Employee::with(['department', 'schedule', 'compensation.items.component'])->whereHas('compensation')
            ->where(fn ($q) => $q->whereNull('join_date')->orWhereDate('join_date', '<=', $to))
            ->where(fn ($q) => $q->where('status', 'active')->orWhereDate('end_date', '>=', $from))
            ->orderBy('full_name')->get();
        if ($employees->isEmpty()) {
            throw new DomainException('Belum ada karyawan aktif yang gajinya sudah diisi (Penggajian › Gaji Karyawan).');
        }

        $ids = [];
        foreach ($employees as $employee) {
            $ids[] = $employee->id;
        }
        $recap = [];
        foreach (Recap::month($from, $ids) as $row) {
            $recap[$row['employee']->id] = $row;
        }
        $history = self::history($run, $ids);

        DB::transaction(function () use ($run, $employees, $ids, $from, $to, $s, $recap, $history) {
            // Dikunci dan dicek ulang: persetujuan yang baru commit tidak boleh dibuka lagi oleh hitung ulang.
            $run = PayrollRun::lockEditable($run, 'Periode yang sudah disetujui tidak bisa dihitung ulang.');
            EmployeeLoan::syncDeductions($run, $ids); // cicilan pinjaman jadi potongan "kasbon" otomatis
            $adjustments = $run->adjustments()->get()->groupBy('employee_id');
            $run->payslips()->delete();
            $totals = ['gross' => 0, 'employer' => 0, 'pph' => 0, 'net' => 0];

            foreach ($employees as $employee) {
                $mine = $adjustments[$employee->id] ?? collect();
                $slip = self::slip($run, $employee, $from, $to, $s, $recap[$employee->id] ?? [], $mine, $history[$employee->id] ?? []);
                if ($slip['payslip']['net_pay'] < 0 && ($trimmed = self::trimLoanDeduction($mine, -$slip['payslip']['net_pay'])) > 0) {
                    // Cicilan/pelunasan pinjaman dikurangi seperlunya (bukan pajak, jadi hitung ulang slipnya persis); sisanya tetap jadi tagihan di pinjaman.
                    $slip = self::slip($run, $employee, $from, $to, $s, $recap[$employee->id] ?? [], $mine->reject(fn (PayrollAdjustment $a) => $a->amount <= 0), $history[$employee->id] ?? []);
                    $slip['payslip']['details']['warnings'][] = 'Potongan pinjaman dikurangi '.Money::rp($trimmed).' karena gaji tidak cukup; sisanya tetap tercatat di pinjaman karyawan.';
                }
                $payslip = $run->payslips()->create($slip['payslip']);
                $payslip->lines()->createMany($slip['lines']);
                $totals['gross'] += $slip['payslip']['gross_cash'];
                $totals['employer'] += $slip['employer'];
                $totals['pph'] += $slip['payslip']['pph21'];
                $totals['net'] += $slip['payslip']['net_pay'];
            }

            $run->update([
                'status' => 'calculated', 'calculated_at' => now(), 'employee_count' => $employees->count(),
                'total_gross' => $totals['gross'], 'total_employer_bpjs' => $totals['employer'], 'total_pph21' => $totals['pph'], 'total_net' => $totals['net'],
            ]);
        });

        return $run->refresh();
    }

    /**
     * Isi THR semua karyawan aktif yang gajinya sudah diisi sebagai penyesuaian jenis `thr` (menggantikan yang lama) pada periode draf.
     *
     * @return int jumlah karyawan yang menerima THR
     */
    public static function fillThr(PayrollRun $run, CarbonInterface $reference): int
    {
        if (! $run->isEditable()) {
            throw new DomainException('Periode yang sudah disetujui tidak bisa diubah.');
        }

        $roundDays = (int) PayrollSettings::get('thr_round_days');
        $count = 0;

        DB::transaction(function () use ($run, $reference, $roundDays, &$count) {
            $run = PayrollRun::lockEditable($run);
            $run->adjustments()->where('type', 'thr')->delete();
            foreach (Employee::active()->whereNotNull('join_date')->with('compensation.items.component')->whereHas('compensation')->get() as $employee) {
                $amount = Thr::amount(self::fixedWage($employee), $employee->join_date, $reference, $roundDays);
                if ($amount <= 0) {
                    continue;
                }
                $run->adjustments()->create([
                    'employee_id' => $employee->id, 'kind' => 'earning', 'type' => 'thr', 'taxable' => true, 'amount' => $amount,
                    'label' => 'THR '.$reference->year.' ('.Thr::months($employee->join_date, $reference, $roundDays).' bulan masa kerja)', 'created_by' => auth()->id(),
                ]);
                $count++;
            }
            $run->update(['thr_reference' => $reference->toDateString()]);
        });

        return $count;
    }

    /**
     * Kurangi potongan pinjaman otomatis sebanyak-banyaknya $short supaya gaji bersih tidak negatif (yang membuat periode tak bisa disetujui).
     *
     * @param  Collection<int, PayrollAdjustment>  $adjustments
     * @return float yang benar-benar dikurangkan
     */
    private static function trimLoanDeduction(Collection $adjustments, float $short): float
    {
        $trimmed = 0.0;
        foreach ($adjustments->filter(fn (PayrollAdjustment $a) => $a->employee_loan_id !== null) as $adj) {
            $cut = min((float) $adj->amount, $short - $trimmed);
            if ($cut <= 0) {
                break;
            }
            $adj->amount = round((float) $adj->amount - $cut, 2);
            $adj->amount > 0 ? $adj->save() : $adj->delete();
            $trimmed += $cut;
        }

        return $trimmed;
    }

    /** Upah tetap sebulan penuh: gaji pokok + tunjangan tetap yang aktif. */
    public static function fixedWage(Employee $employee): int
    {
        $comp = $employee->compensation;
        if (! $comp) {
            return 0;
        }

        return (int) round((float) $comp->base_salary + $comp->items->filter(fn ($i) => $i->component->is_active && $i->component->in_wage)->sum(fn ($i) => (float) $i->amount));
    }

    /**
     * Penghasilan, iuran pensiun, dan PPh 21 bulan-bulan sebelumnya dalam tahun yang sama (slip di sistem + saldo awal), per karyawan.
     *
     * @param  list<int>  $ids
     * @return array<int, array{gross: int, deductions: int, tax: int, months: int, opening: bool}>
     */
    private static function history(PayrollRun $run, array $ids): array
    {
        $out = [];
        $slips = Payslip::whereIn('employee_id', $ids)->whereHas('run', fn ($q) => $q->where('year', $run->year)->where('month', '<', $run->month))->get();
        foreach ($slips->groupBy('employee_id') as $id => $rows) {
            $out[$id] = [
                'gross' => (int) round($rows->sum(fn (Payslip $p) => (float) $p->taxable_gross)),
                'deductions' => (int) round($rows->sum(fn (Payslip $p) => (float) $p->jht_employee + (float) $p->jp_employee)),
                'tax' => (int) round($rows->sum(fn (Payslip $p) => (float) $p->pph21)),
                'months' => $rows->count(), 'opening' => false,
            ];
        }
        foreach (Opening::whereIn('employee_id', $ids)->where('year', $run->year)->get() as $o) {
            $row = $out[$o->employee_id] ?? ['gross' => 0, 'deductions' => 0, 'tax' => 0, 'months' => 0, 'opening' => false];
            $out[$o->employee_id] = [
                'gross' => $row['gross'] + (int) round((float) $o->gross), 'deductions' => $row['deductions'] + (int) round((float) $o->deductions),
                'tax' => $row['tax'] + (int) round((float) $o->pph21), 'months' => $row['months'] + $o->months, 'opening' => true,
            ];
        }

        return $out;
    }

    /**
     * @param  array<string, mixed>  $s
     * @param  array<string, mixed>  $recap
     * @param  Collection<int, PayrollAdjustment>  $adjustments
     * @param  array{gross?: int, deductions?: int, tax?: int, months?: int, opening?: bool}  $history
     * @return array{payslip: array<string, mixed>, lines: list<array<string, mixed>>, employer: int}
     */
    private static function slip(PayrollRun $run, Employee $employee, CarbonImmutable $from, CarbonImmutable $to, array $s, array $recap, $adjustments, array $history): array
    {
        $comp = $employee->compensation;
        $schedule = $employee->workSchedule();
        $warnings = [];
        $blocker = null;

        // Bagian bulan bekerja: masuk atau berhenti di tengah bulan dihitung menurut hari kerja.
        $monthDays = Workdays::count($schedule, $from, $to);
        $winFrom = $employee->join_date && $employee->join_date->gt($from) ? CarbonImmutable::instance($employee->join_date) : $from;
        $winTo = $employee->end_date && $employee->end_date->lt($to) ? CarbonImmutable::instance($employee->end_date) : $to;
        $ratio = 1.0;
        if ($winFrom->gt($from) || $winTo->lt($to)) {
            $ratio = $monthDays > 0 && $winFrom->lte($winTo) ? min(1.0, Workdays::count($schedule, $winFrom, $winTo) / $monthDays) : 0.0;
        }
        $prorate = fn (float $amount): int => (int) floor($amount * $ratio);

        $lines = [];
        $add = function (string $kind, string $code, string $label, int $amount) use (&$lines): void {
            $lines[] = ['kind' => $kind, 'code' => $code, 'label' => $label, 'amount' => $amount, 'sort' => count($lines)];
        };

        // Penghasilan tetap.
        $base = $prorate((float) $comp->base_salary);
        $add('earning', 'base', 'Gaji pokok', $base);
        $taxable = $base;
        $fixedAllowance = 0;
        $otherAllowance = 0;
        $fullWage = (float) $comp->base_salary;
        foreach ($comp->items as $item) {
            if (! $item->component->is_active) {
                continue;
            }
            $amount = $prorate((float) $item->amount);
            $add('earning', $item->component->code, $item->component->name, $amount);
            if ($item->component->in_wage) {
                $fixedAllowance += $amount;
                $fullWage += (float) $item->amount;
            } else {
                $otherAllowance += $amount;
            }
            $item->component->taxable && $taxable += $amount;
        }

        // Potongan alfa dan lembur dari absensi.
        $absent = (int) ($recap['absent'] ?? 0);
        $perDay = $monthDays > 0 ? (int) floor($fullWage / $monthDays) : 0;
        $absence = $s['absence_deduction'] ? min($absent * $perDay, $base + $fixedAllowance) : 0;
        $weighted = (float) ($recap['overtime_weighted'] ?? 0);
        $overtime = (int) floor($weighted * $fullWage / max(1, (int) $s['overtime_divisor']));
        if ($overtime > 0) {
            $add('earning', 'overtime', 'Lembur ('.rtrim(rtrim(number_format($weighted, 2, ',', ''), '0'), ',').' jam setara upah)', $overtime);
            $taxable += $overtime;
        }

        // Penyesuaian: bonus, THR, kasbon, dan sebagainya.
        $bonus = 0;
        $thr = 0;
        $otherDeductions = 0;
        foreach ($adjustments as $adj) {
            $amount = (int) round((float) $adj->amount);
            if ($adj->kind === 'earning') {
                $add('earning', $adj->type, $adj->label, $amount);
                $adj->type === 'thr' ? $thr += $amount : $bonus += $amount;
                $adj->taxable && $taxable += $amount;
            } else {
                $add('deduction', $adj->type, $adj->label, $amount);
                $otherDeductions += $amount;
            }
        }
        $cash = $base + $fixedAllowance + $otherAllowance + $overtime + $bonus + $thr;

        // BPJS.
        $wage = $base + $fixedAllowance;
        $b = Bpjs::compute($wage, $comp->bpjs(), $s);
        $employerBpjs = $b['kes_employer'] + $b['jht_employer'] + $b['jp_employer'] + $b['jkk'] + $b['jkm'];
        $employeeBpjs = $b['kes_employee'] + $b['jht_employee'] + $b['jp_employee'];

        // PPh 21: TER biasa; masa pajak terakhir (Desember atau bulan berhenti) dihitung ulang setahun.
        $status = $comp->tax_status;
        $noTaxId = blank($employee->nik) && blank($employee->npwp);
        $pre = $taxable - $absence + $b['jkk'] + $b['jkm'] + $b['kes_employer']; // premi yang dibayar pemberi kerja termasuk penghasilan bruto (PMK 168/2023 Pasal 5)
        $companyPays = $comp->tax_borne_by === 'company';
        $isFinal = $run->month === 12 || ($employee->end_date && $employee->end_date->between($from, $to));
        $details = ['category' => Pph21::category($status), 'ptkp' => Pph21::ptkp($status), 'prorate' => round($ratio, 4), 'absent_days' => $absent, 'overtime_weighted' => $weighted];

        if ($isFinal && ($history['months'] ?? 0) === 0 && $employee->join_date && $employee->join_date->lt($from) && $run->month > 1) {
            // Tidak ada riwayat Januari sampai bulan lalu: hitung ulang setahun akan salah; pakai TER dan minta saldo awal diisi.
            $isFinal = false;
            $blocker = 'saldo_awal';
            $warnings[] = 'Belum ada riwayat penghasilan dan PPh 21 bulan sebelumnya pada tahun ini. Isi Saldo Awal PPh 21 karyawan ini lalu hitung ulang; PPh 21 sementara dihitung dengan TER.';
        }

        if (! $isFinal) {
            $allowance = $companyPays ? Pph21::grossUp(fn (int $t) => Pph21::ter($status, $pre + $t, $noTaxId)) : 0;
            $taxableGross = $pre + $allowance;
            $pph = Pph21::ter($status, $taxableGross, $noTaxId);
            $method = 'ter';
            $details['ter_rate'] = TerTables::rate($details['category'], $taxableGross);
        } else {
            $final = fn (int $t): array => Pph21::finalMonth(
                $status, ($history['gross'] ?? 0) + $pre + $t, ($history['deductions'] ?? 0) + $b['jht_employee'] + $b['jp_employee'], // yang boleh dikurangkan: iuran JHT dan JP pegawai
                ($history['months'] ?? 0) + 1, $history['tax'] ?? 0, $noTaxId,
            );
            $allowance = $companyPays ? Pph21::grossUp(fn (int $t) => $final($t)['due']) : 0;
            $taxableGross = $pre + $allowance;
            $result = $final($allowance);
            $pph = $result['due'];
            $method = 'final';
            $details['final'] = $result;
        }
        $noTaxId && $warnings[] = 'NIK/NPWP karyawan belum diisi: PPh 21 dikenakan tarif 20% lebih tinggi.';
        if ($status !== Pph21::statusFor($employee->marital_status, (int) $employee->dependents)) {
            $warnings[] = 'Status PTKP di data gaji ('.$status.') berbeda dari status perkawinan/tanggungan di data karyawan.';
        }

        // Rincian potongan dan penghasilan bersih.
        $absence > 0 && $add('deduction', 'absence', "Potongan alfa ({$absent} hari)", $absence);
        $allowance > 0 && $add('earning', 'tax_allowance', 'Tunjangan PPh 21', $allowance);
        $b['kes_employee'] > 0 && $add('deduction', 'kes_employee', 'BPJS Kesehatan ('.self::pct($s['kes_employee_pct']).')', $b['kes_employee']);
        $b['jht_employee'] > 0 && $add('deduction', 'jht_employee', 'BPJS JHT ('.self::pct($s['jht_employee_pct']).')', $b['jht_employee']);
        $b['jp_employee'] > 0 && $add('deduction', 'jp_employee', 'BPJS Jaminan Pensiun ('.self::pct($s['jp_employee_pct']).')', $b['jp_employee']);
        $pph >= 0 ? $add('deduction', 'pph21', 'PPh 21', $pph) : $add('earning', 'pph21_refund', 'Kelebihan potong PPh 21 dikembalikan', -$pph);
        foreach ([['jkk', 'JKK'], ['jkm', 'JKM'], ['kes_employer', 'BPJS Kesehatan (perusahaan)'], ['jht_employer', 'JHT (perusahaan)'], ['jp_employer', 'Jaminan Pensiun (perusahaan)']] as [$key, $label]) {
            $b[$key] > 0 && $add('employer', $key, $label, $b[$key]);
        }

        $net = $cash + $allowance - $absence - $employeeBpjs - $pph - $otherDeductions;
        $round = max(1, (int) $s['net_round']);
        $round > 1 && $net = (int) (floor($net / $round) * $round);
        if ($net < 0) {
            $blocker ??= 'gaji_negatif';
            $warnings[] = 'Gaji bersih negatif: potongan melebihi penghasilan. Periksa kasbon atau potongan lain.';
        }
        $details['warnings'] = $warnings;
        $details['blocker'] = $blocker;

        return [
            'employer' => $employerBpjs,
            'lines' => $lines,
            'payslip' => [
                'employee_id' => $employee->id, 'employee_no' => $employee->employee_no, 'employee_name' => $employee->full_name,
                'department' => $employee->department?->name, 'job_title' => $employee->job_title, 'tax_status' => $status, 'tax_borne_by' => $comp->tax_borne_by,
                'tax_id_missing' => $noTaxId, 'join_date' => $employee->join_date, 'prorate' => round($ratio, 4), 'workdays' => $monthDays, 'absent_days' => $absent,
                'base_salary' => $base, 'fixed_allowance' => $fixedAllowance, 'other_allowance' => $otherAllowance, 'overtime' => $overtime, 'bonus' => $bonus, 'thr' => $thr,
                'gross_cash' => $cash, 'jkk' => $b['jkk'], 'jkm' => $b['jkm'], 'kes_employer' => $b['kes_employer'], 'jht_employer' => $b['jht_employer'], 'jp_employer' => $b['jp_employer'],
                'kes_employee' => $b['kes_employee'], 'jht_employee' => $b['jht_employee'], 'jp_employee' => $b['jp_employee'],
                'tax_allowance' => $allowance, 'taxable_gross' => $taxableGross, 'pph21' => $pph, 'pph21_method' => $method,
                'deductions_other' => $absence + $otherDeductions, 'net_pay' => $net, 'details' => $details,
            ],
        ];
    }

    private static function pct(float|int $value): string
    {
        return rtrim(rtrim(number_format((float) $value, 2, ',', ''), '0'), ',').'%';
    }
}
