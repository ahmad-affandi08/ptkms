<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\Pph21;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Laporan PPh 21 tahunan dan iuran BPJS bulanan: data untuk diisikan ke bukti potong/e-Bupot dan setoran BPJS, bukan berkas unggah resmi. */
class ReportController extends Controller
{
    private const BPJS = ['kes_employer' => 'Kesehatan perusahaan', 'kes_employee' => 'Kesehatan pegawai', 'jht_employer' => 'JHT perusahaan', 'jht_employee' => 'JHT pegawai',
        'jp_employer' => 'JP perusahaan', 'jp_employee' => 'JP pegawai', 'jkk' => 'JKK', 'jkm' => 'JKM'];

    public function pph21(Request $request): Response
    {
        $year = $this->year($request);
        $rows = $this->pph21Rows($year);

        return Inertia::render('admin/payroll/reports/pph21', [
            'year' => $year, 'years' => $this->years(),
            'rows' => array_map(fn (array $r) => [
                'id' => $r['employee_id'], 'name' => $r['name'], 'employee_no' => $r['employee_no'], 'months' => $r['months'], 'gross' => $r['gross'], 'tax' => $r['tax'],
                'method' => $r['method'], 'is_final' => $r['is_final'],
            ], $rows),
            'totals' => ['gross' => array_sum(array_column($rows, 'gross')), 'tax' => array_sum(array_column($rows, 'tax'))],
            'urls' => ['index' => route('admin.payroll.reports.pph21'), 'csv' => route('admin.payroll.reports.pph21-csv', ['year' => $year]), 'bpjs' => route('admin.payroll.reports.bpjs')],
        ]);
    }

    public function pph21Csv(Request $request): StreamedResponse
    {
        $year = $this->year($request);
        $sensitive = (bool) $request->user()?->can('karyawan.data-sensitif');
        $rows = [];

        foreach ($this->pph21Rows($year) as $r) {
            $f = $r['final'];
            $notes = [$r['is_final'] ? 'Sesuai perhitungan masa pajak terakhir' : 'Perkiraan: belum ada perhitungan masa pajak terakhir tahun ini', $sensitive ? null : 'NIK/NPWP disembunyikan (butuh izin data sensitif karyawan)'];
            $rows[] = [
                $r['name'], $sensitive ? $r['nik'] : '', $sensitive ? $r['npwp'] : '', $r['tax_status'], $r['first_month'], $r['last_month'],
                $f['gross'], $f['job_cost'], $f['deductions'], $f['net'], $f['ptkp'], $f['taxable'], $f['annual_tax'], $r['tax'], implode('. ', array_filter($notes)),
            ];
        }

        return PayslipController::csv("pph21-$year.csv", 'Laporan PPh 21', "Tahun $year", ['Nama', 'NIK', 'NPWP', 'Status PTKP', 'Masa awal', 'Masa akhir', 'Penghasilan bruto', 'Biaya jabatan', 'Iuran pensiun (JHT+JP pegawai)',
            'Penghasilan neto', 'PTKP', 'PKP', 'PPh 21 terutang setahun', 'PPh 21 dipotong', 'Catatan'], $rows);
    }

    public function bpjs(Request $request): Response
    {
        [$year, $month] = $this->period($request);
        $run = PayrollRun::where('year', $year)->where('month', $month)->first();
        $rows = $this->bpjsRows($run);

        return Inertia::render('admin/payroll/reports/bpjs', [
            'year' => $year, 'month' => $month, 'years' => $this->years(), 'months' => PayslipController::MONTHS, 'columns' => self::BPJS,
            'run' => $run ? ['status' => $run->status, 'url' => route('admin.payroll.runs.show', $run)] : null,
            'rows' => $rows,
            'totals' => $this->totals($rows),
            'urls' => ['index' => route('admin.payroll.reports.bpjs'), 'csv' => route('admin.payroll.reports.bpjs-csv', ['year' => $year, 'month' => $month]), 'pph21' => route('admin.payroll.reports.pph21')],
        ]);
    }

    public function bpjsCsv(Request $request): StreamedResponse
    {
        [$year, $month] = $this->period($request);
        $rows = $this->bpjsRows(PayrollRun::where('year', $year)->where('month', $month)->first());
        $rows || throw new \DomainException('Periode gaji bulan ini belum dihitung.');
        $line = fn (array $r): array => [...array_map(fn (string $k) => $r[$k], array_keys(self::BPJS)), $r['total']];

        return PayslipController::csv("bpjs-$year-".sprintf('%02d', $month).'.csv', 'Rekap Iuran BPJS', PayslipController::MONTHS[$month]." $year", ['No. induk', 'Nama', ...array_values(self::BPJS), 'Total disetor'], [
            ...array_map(fn (array $r): array => [$r['employee_no'], $r['name'], ...$line($r)], $rows),
            ['', 'Total', ...$line($this->totals($rows))],
        ]);
    }

    /**
     * Iuran per karyawan untuk satu periode; kosong bila periode belum dihitung. Periode yang belum disetujui masih bisa berubah.
     *
     * @return array<int, array<string, mixed>>
     */
    private function bpjsRows(?PayrollRun $run): array
    {
        if (! $run || $run->status === 'draft') {
            return [];
        }

        return $run->payslips()->orderBy('employee_name')->get()->map(function (Payslip $p): array {
            $row = ['id' => $p->id, 'employee_no' => $p->employee_no, 'name' => $p->employee_name];
            foreach (array_keys(self::BPJS) as $key) {
                $row[$key] = (int) round((float) $p->getAttribute($key));
            }
            $row['total'] = array_sum(array_intersect_key($row, self::BPJS));

            return $row;
        })->all();
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<string, int>
     */
    private function totals(array $rows): array
    {
        $totals = [];
        foreach ([...array_keys(self::BPJS), 'total'] as $key) {
            $totals[$key] = (int) array_sum(array_column($rows, $key));
        }

        return $totals;
    }

    /**
     * Penghasilan dan PPh 21 setahun per karyawan: slip periode disetujui/dibayar ditambah saldo awal. Tanpa slip masa pajak terakhir,
     * rincian setahun dihitung sebagai perkiraan memakai aturan yang sama dengan masa pajak terakhir.
     *
     * @return list<array<string, mixed>>
     */
    private function pph21Rows(int $year): array
    {
        $slips = Payslip::query()->join('payroll_runs', 'payroll_runs.id', '=', 'payslips.payroll_run_id')
            ->whereIn('payroll_runs.status', ['approved', 'paid'])->where('payroll_runs.year', $year)
            ->select('payslips.*', 'payroll_runs.month as run_month')->orderBy('payroll_runs.month')->get()->groupBy('employee_id');
        $openings = Opening::where('year', $year)->get()->keyBy('employee_id');
        $ids = $slips->keys()->merge($openings->keys())->unique()->values()->all();
        $employees = Employee::with('compensation')->whereIn('id', $ids)->get()->keyBy('id');
        $rows = [];

        foreach ($ids as $id) {
            $mine = $slips[$id] ?? collect();
            $opening = $openings[$id] ?? null;
            $employee = $employees[$id] ?? null;
            $months = $mine->count() + (int) $opening?->months;
            $gross = (int) round($mine->sum(fn (Payslip $p) => (float) $p->taxable_gross) + (float) $opening?->gross);
            if ($months === 0 && $gross === 0) {
                continue;
            }
            $tax = (int) round($mine->sum(fn (Payslip $p) => (float) $p->pph21) + (float) $opening?->pph21);
            $deductions = (int) round($mine->sum(fn (Payslip $p) => (float) $p->jht_employee + (float) $p->jp_employee) + (float) $opening?->deductions);
            $last = $mine->last();
            $status = $last->tax_status ?? $employee?->compensation->tax_status ?? 'TK/0';
            $noTaxId = $last ? (bool) $last->tax_id_missing : blank($employee?->nik) && blank($employee?->npwp);
            $finalSlip = $mine->first(fn (Payslip $p) => $p->pph21_method === 'final' && isset($p->details['final']));

            $rows[] = [
                'employee_id' => $id, 'name' => $last->employee_name ?? $employee->full_name ?? '-', 'employee_no' => $last->employee_no ?? $employee?->employee_no,
                'nik' => $employee?->nik, 'npwp' => $employee?->npwp, 'tax_status' => $status, 'months' => $months, 'gross' => $gross, 'tax' => $tax,
                'method' => $last?->pph21_method, 'is_final' => (bool) $finalSlip,
                'first_month' => $opening && $opening->months > 0 ? 1 : (int) ($mine->first()->run_month ?? 1), 'last_month' => (int) ($last->run_month ?? $opening?->months),
                'final' => $finalSlip ? $finalSlip->details['final'] : Pph21::finalMonth($status, $gross, $deductions, max(1, $months), $tax, $noTaxId),
            ];
        }

        usort($rows, fn (array $a, array $b) => strcasecmp($a['name'], $b['name']));

        return $rows;
    }

    private function year(Request $request): int
    {
        $year = $request->integer('year');

        return $year >= 2000 && $year <= 2100 ? $year : now()->year;
    }

    /** @return array{int, int} tahun dan bulan; bawaan: periode terakhir yang sudah dihitung, atau bulan ini. */
    private function period(Request $request): array
    {
        $year = $request->integer('year');
        $month = $request->integer('month');
        if ($year >= 2000 && $year <= 2100 && $month >= 1 && $month <= 12) {
            return [$year, $month];
        }
        $latest = PayrollRun::where('status', '!=', 'draft')->orderByDesc('year')->orderByDesc('month')->first(['year', 'month']);

        return $latest ? [$latest->year, $latest->month] : [now()->year, now()->month];
    }

    /** @return array<int, int> */
    private function years(): array
    {
        return PayrollRun::query()->pluck('year')->push(now()->year)->unique()->sortDesc()->values()->map(fn ($y) => (int) $y)->all();
    }
}
