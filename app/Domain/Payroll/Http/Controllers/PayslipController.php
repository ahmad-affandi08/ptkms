<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Models\PayslipLine;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\ChromePdf;
use App\Support\Money;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Slip gaji (layar dan PDF), berkas transfer bank, dan rekap seluruh slip satu periode. */
class PayslipController extends Controller
{
    public const MONTHS = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    public function show(Request $request, Payslip $payslip): Response
    {
        $viewer = $request->user();
        $seesAll = (bool) $viewer?->can('gaji.lihat');
        $data = self::data($payslip);

        return Inertia::render('admin/payroll/payslips/show', [
            'slip' => $data,
            // Peringatan perhitungan (NIK kosong, status PTKP berbeda, dll.) untuk pengelola gaji, bukan untuk pemilik slip.
            'warnings' => $seesAll ? array_values($payslip->details['warnings'] ?? []) : [],
            'urls' => [
                'back' => $seesAll ? route('admin.payroll.runs.show', $payslip->run) : route('admin.payroll.my-payslips.index'),
                'pdf' => route('admin.payroll.payslips.pdf', [$payslip, 'download' => 1]),
            ],
        ]);
    }

    public function pdf(Request $request, Payslip $payslip): HttpResponse
    {
        $name = $this->filename($payslip);
        $disposition = HeaderUtils::makeDisposition($request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, $name);

        return response(ChromePdf::render(self::html($payslip)), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition, 'Cache-Control' => 'private, no-store']);
    }

    /** HTML slip untuk dicetak Chrome; dipisah supaya bisa diuji tanpa Chrome. */
    public static function html(Payslip $payslip): string
    {
        $data = self::data($payslip);

        return view('payroll.payslip', [
            'slip' => $data, 'title' => 'SLIP GAJI', 'company' => Setting::get(),
            'meta' => ['Periode' => $data['period'], 'No. induk' => $data['employee_no']],
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(resource_path('report/logo.png'))),
        ])->render();
    }

    /** Berkas transfer gaji untuk bank: hanya periode yang sudah disetujui, hanya slip dengan gaji bersih positif. */
    public function bankCsv(PayrollRun $run): StreamedResponse
    {
        $run->isPublished() || throw new DomainException('Berkas transfer hanya tersedia setelah periode disetujui.');
        $period = self::period($run);
        $slips = $run->payslips()->with('employee:id,bank_name,bank_account_no,bank_account_name')->where('net_pay', '>', 0)->orderBy('employee_name')->get();

        return self::csv("transfer-gaji-{$run->year}-".sprintf('%02d', $run->month).'.csv', ['No', 'No. induk', 'Nama', 'Bank', 'No. rekening', 'Nama pemilik rekening', 'Jumlah', 'Keterangan', 'Catatan'],
            $slips->map(function (Payslip $p, int $i) use ($period): array {
                $e = $p->employee;
                $complete = filled($e->bank_name) && filled($e->bank_account_no);

                return [$i + 1, $p->employee_no, $p->employee_name, $e->bank_name, $e->bank_account_no, $e->bank_account_name, (int) round((float) $p->net_pay), "Gaji $period", $complete ? '' : 'Rekening belum diisi'];
            })->all());
    }

    /** Rekap semua kolom slip per karyawan untuk periode yang sudah dihitung. */
    public function recapCsv(PayrollRun $run): StreamedResponse
    {
        $slips = $run->payslips()->orderBy('employee_name')->get();
        $slips->isEmpty() && throw new DomainException('Periode ini belum dihitung.');
        $int = fn (string|float|null $v): int => (int) round((float) $v);

        return self::csv("rekap-gaji-{$run->year}-".sprintf('%02d', $run->month).'.csv', [
            'No. induk', 'Nama', 'Departemen', 'Gaji pokok', 'Tunjangan tetap', 'Tunjangan lain', 'Lembur', 'Bonus', 'THR', 'Penghasilan tunai', 'Tunjangan PPh 21',
            'BPJS Kesehatan pegawai', 'JHT pegawai', 'JP pegawai', 'PPh 21', 'Potongan lain', 'Gaji bersih',
            'BPJS Kesehatan perusahaan', 'JHT perusahaan', 'JP perusahaan', 'JKK', 'JKM',
        ], $slips->map(fn (Payslip $p): array => [
            $p->employee_no, $p->employee_name, $p->department, $int($p->base_salary), $int($p->fixed_allowance), $int($p->other_allowance), $int($p->overtime), $int($p->bonus), $int($p->thr),
            $int($p->gross_cash), $int($p->tax_allowance), $int($p->kes_employee), $int($p->jht_employee), $int($p->jp_employee), $int($p->pph21), $int($p->deductions_other), $int($p->net_pay),
            $int($p->kes_employer), $int($p->jht_employer), $int($p->jp_employer), $int($p->jkk), $int($p->jkm),
        ])->all());
    }

    /**
     * CSV ber-BOM UTF-8 (supaya Excel membaca huruf dengan benar), pola yang sama dengan Rekap Absensi.
     *
     * @param  list<string>  $header
     * @param  array<int, array<int, mixed>>  $rows
     */
    public static function csv(string $filename, array $header, array $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($header, $rows) {
            $out = fopen('php://output', 'w') ?: throw new \RuntimeException('Tidak bisa membuka keluaran.');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $header);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public static function period(PayrollRun $run): string
    {
        return self::MONTHS[$run->month].' '.$run->year;
    }

    private function filename(Payslip $payslip): string
    {
        $no = trim((string) preg_replace('/[^A-Za-z0-9._-]+/', '-', (string) ($payslip->employee_no ?: $payslip->employee_id)), '-');

        return "slip-$no-{$payslip->run->year}-".sprintf('%02d', $payslip->run->month).'.pdf';
    }

    /**
     * Angka slip untuk layar dan PDF (uang mentah, tampilan lewat Money di frontend).
     *
     * @return array<string, mixed>
     */
    private static function data(Payslip $payslip): array
    {
        $payslip->loadMissing(['run', 'lines']);
        $by = $payslip->lines->groupBy('kind');
        $pick = fn (string $kind): array => ($by[$kind] ?? collect())->map(fn (PayslipLine $l): array => ['label' => $l->label, 'amount' => (float) $l->amount])->values()->all();
        $sum = fn (array $rows): float => array_sum(array_column($rows, 'amount'));
        [$earnings, $deductions] = [$pick('earning'), $pick('deduction')];
        $net = (float) $payslip->net_pay;
        $d = $payslip->details ?? [];
        $final = $payslip->pph21_method === 'final' && isset($d['final']) ? $d['final'] : null;

        return [
            'id' => $payslip->id,
            'period' => self::period($payslip->run),
            'run_status' => $payslip->run->status,
            'employee_no' => $payslip->employee_no, 'employee_name' => $payslip->employee_name, 'department' => $payslip->department, 'job_title' => $payslip->job_title,
            'tax_status' => $payslip->tax_status, 'tax_category' => $d['category'] ?? null, 'tax_borne_by' => $payslip->tax_borne_by,
            'workdays' => $payslip->workdays, 'absent_days' => $payslip->absent_days, 'prorate' => (float) $payslip->prorate,
            'earnings' => $earnings, 'deductions' => $deductions, 'employer' => $pick('employer'),
            'total_earnings' => $sum($earnings), 'total_deductions' => $sum($deductions),
            // Selisih hanya muncul bila aturan pembulatan gaji bersih aktif.
            'rounding' => round($sum($earnings) - $sum($deductions) - $net, 2),
            'gross_cash' => (float) $payslip->gross_cash, 'net_pay' => $net,
            'net_words' => $net > 0 ? ucfirst(Money::words((int) round($net))) : null,
            'tax' => $final
                ? ['method' => 'final', ...$final]
                : ['method' => 'ter', 'category' => $d['category'] ?? null, 'taxable_gross' => (float) $payslip->taxable_gross, 'rate' => $d['ter_rate'] ?? null, 'pph21' => (float) $payslip->pph21],
        ];
    }
}
