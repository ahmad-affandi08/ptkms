<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\Pph21;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Support\Biz;
use App\Support\ChromePdf;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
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
                'method' => $r['method'], 'is_final' => $r['is_final'], 'a1' => route('admin.payroll.reports.pph21-a1', [$r['employee_id'], 'year' => $year]),
            ], $rows),
            'totals' => ['gross' => array_sum(array_column($rows, 'gross')), 'tax' => array_sum(array_column($rows, 'tax'))],
            'urls' => ['index' => route('admin.payroll.reports.pph21'), 'csv' => route('admin.payroll.reports.pph21-csv', ['year' => $year]), 'bpjs' => route('admin.payroll.reports.bpjs'), 'sptMasa' => route('admin.payroll.reports.spt-masa')],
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

    /** Ringkasan bukti potong tahunan satu karyawan (PDF A4 hitam putih). Bukan Bukti Pemotongan resmi: itu dibuat lewat Coretax/eBupot. */
    public function a1(Request $request, int $recipient): HttpResponse
    {
        $year = $this->year($request);
        $html = $this->a1Html($year, $recipient, (bool) $request->user()?->can('karyawan.data-sensitif'));
        $disposition = HeaderUtils::makeDisposition($request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, "ringkasan-bukti-potong-pph21-$year-$recipient.pdf");

        return response(ChromePdf::render($html), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition, 'Cache-Control' => 'private, no-store']);
    }

    /** HTML ringkasan untuk dicetak Chrome; 404 bila karyawan tidak punya slip disetujui atau saldo awal pada tahun itu. */
    public function a1Html(int $year, int $employeeId, bool $sensitive): string
    {
        $r = collect($this->pph21Rows($year))->firstWhere('employee_id', $employeeId) ?? abort(404);
        $employee = Employee::findOrFail($employeeId); // tanpa pengikat rute `employee`: pemegang gaji.lihat tidak selalu boleh melihat daftar karyawan
        // Disamarkan tanpa izin data sensitif, sama seperti CSV.
        $secret = fn (?string $v): string => $sensitive ? (filled($v) ? $v : 'Belum diisi') : 'Disamarkan (butuh izin data sensitif karyawan)';

        return view('payroll.a1', [
            'title' => 'RINGKASAN BUKTI POTONG PPh 21', 'company' => Setting::get(), 'year' => $year, 'row' => $r, 'f' => $r['final'], 'estimate' => ! $r['is_final'],
            'masa' => sprintf('%02d - %02d', $r['first_month'], $r['last_month']),
            'meta' => ['Tahun pajak' => $year, 'Masa perolehan' => sprintf('%02d - %02d', $r['first_month'], $r['last_month'])],
            'person' => ['name' => $r['name'], 'nik' => $secret($r['nik']), 'npwp' => $secret($r['npwp']), 'status' => $r['tax_status'], 'gender' => ['L' => 'Laki-laki', 'P' => 'Perempuan'][$employee->gender] ?? null,
                'address' => $employee->address, 'job_title' => $employee->job_title],
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(resource_path('report/logo.png'))),
        ])->render();
    }

    /** Rekap bulanan untuk mengisi SPT Masa PPh 21: hanya periode yang sudah disetujui atau dibayar. */
    public function sptMasa(Request $request): Response
    {
        [$year, $month] = $this->period($request, published: true);
        $run = $this->publishedRun($year, $month);
        $sensitive = (bool) $request->user()?->can('karyawan.data-sensitif');
        $rows = $this->sptRows($run);
        $due = Carbon::create($year, $month, 1)->addMonth();

        return Inertia::render('admin/payroll/reports/spt-masa', [
            'year' => $year, 'month' => $month, 'years' => $this->years(), 'months' => PayslipController::MONTHS, 'sensitive' => $sensitive,
            'run' => $run ? ['status' => $run->status, 'url' => route('admin.payroll.runs.show', $run)] : null,
            'rows' => array_map(fn (array $r) => [
                'id' => $r['id'], 'employee_no' => $r['employee_no'], 'name' => $r['name'], 'tax_id' => $sensitive ? ($r['npwp'] ?: $r['nik']) : null, 'tax_status' => $r['tax_status'],
                'gross' => $r['gross'], 'method' => $r['method'], 'ter_rate' => $r['ter_rate'], 'tax' => $r['tax'],
            ], $rows),
            'summary' => ['recipients' => count($rows), 'gross' => array_sum(array_column($rows, 'gross')), 'tax' => array_sum(array_column($rows, 'tax'))],
            'deadlines' => ['pay' => $due->copy()->day(15)->translatedFormat('d F Y'), 'file' => $due->copy()->day(20)->translatedFormat('d F Y')],
            'urls' => ['index' => route('admin.payroll.reports.spt-masa'), 'csv' => route('admin.payroll.reports.spt-masa-csv', ['year' => $year, 'month' => $month]),
                'pph21' => route('admin.payroll.reports.pph21'), 'bpjs' => route('admin.payroll.reports.bpjs')],
        ]);
    }

    public function sptMasaCsv(Request $request): StreamedResponse
    {
        [$year, $month] = $this->period($request, published: true);
        $rows = $this->sptRows($this->publishedRun($year, $month));
        $rows || throw new DomainException('Belum ada periode gaji yang disetujui untuk bulan ini.');
        $sensitive = (bool) $request->user()?->can('karyawan.data-sensitif');

        // Urutan mengikuti Formulir 1721-I (PER-2/PJ/2024: NPWP/NIK, nama, kode objek pajak, bruto, PPh dipotong); kolom sesudahnya info sistem dan belum tentu ada di templat impor Coretax.
        $lines = array_map(fn (array $r): array => [
            $sensitive ? ($r['npwp'] ?: $r['nik']) : '', $r['name'], '21-100-01', $r['gross'], $r['tax'], $r['tax_status'], $r['method'] === 'final' ? 'Tarif Pasal 17 (masa pajak terakhir)' : 'TER', $r['ter_rate'],
            implode('. ', array_filter([$r['method'] === 'final' ? 'Masa pajak terakhir: bukti potong tahunan' : null, $sensitive ? null : 'NIK/NPWP disembunyikan (butuh izin data sensitif karyawan)'])),
        ], $rows);

        return PayslipController::csv("spt-masa-pph21-$year-".sprintf('%02d', $month).'.csv', 'Rekap SPT Masa PPh 21', PayslipController::MONTHS[$month]." $year",
            ['NPWP/NIK', 'Nama', 'Kode objek pajak', 'Penghasilan bruto', 'PPh 21 dipotong', 'Status PTKP', 'Metode', 'Tarif TER (%)', 'Catatan'], [
                ...$lines, ['', 'Total '.count($rows).' penerima', '', array_sum(array_column($rows, 'gross')), array_sum(array_column($rows, 'tax')), '', '', '', ''],
            ]);
    }

    private function publishedRun(int $year, int $month): ?PayrollRun
    {
        return PayrollRun::where('year', $year)->where('month', $month)->whereIn('status', ['approved', 'paid'])->first();
    }

    /**
     * Satu baris per slip pada periode yang sudah disetujui; kosong bila periode belum disetujui.
     *
     * @return array<int, array<string, mixed>>
     */
    private function sptRows(?PayrollRun $run): array
    {
        if (! $run?->isPublished()) {
            return [];
        }

        return $run->payslips()->with('employee:id,nik,npwp')->orderBy('employee_name')->get()->map(fn (Payslip $p): array => [
            'id' => $p->id, 'employee_no' => $p->employee_no, 'name' => $p->employee_name, 'nik' => $p->employee?->nik, 'npwp' => $p->employee?->npwp, 'tax_status' => $p->tax_status,
            'gross' => (int) round((float) $p->taxable_gross), 'method' => $p->pph21_method, 'ter_rate' => $p->pph21_method === 'ter' ? ($p->details['ter_rate'] ?? null) : null, 'tax' => (int) round((float) $p->pph21),
        ])->all();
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
            'urls' => ['index' => route('admin.payroll.reports.bpjs'), 'csv' => route('admin.payroll.reports.bpjs-csv', ['year' => $year, 'month' => $month]), 'pph21' => route('admin.payroll.reports.pph21'), 'sptMasa' => route('admin.payroll.reports.spt-masa')],
        ]);
    }

    public function bpjsCsv(Request $request): StreamedResponse
    {
        [$year, $month] = $this->period($request);
        $rows = $this->bpjsRows(PayrollRun::where('year', $year)->where('month', $month)->first());
        $rows || throw new DomainException('Periode gaji bulan ini belum dihitung.');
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

        return $year >= 2000 && $year <= 2100 ? $year : Biz::today()->year;
    }

    /** @return array{int, int} tahun dan bulan; bawaan: periode terakhir yang sudah dihitung (atau yang sudah disetujui bila `$published`), atau bulan ini. */
    private function period(Request $request, bool $published = false): array
    {
        $year = $request->integer('year');
        $month = $request->integer('month');
        if ($year >= 2000 && $year <= 2100 && $month >= 1 && $month <= 12) {
            return [$year, $month];
        }
        $latest = PayrollRun::query()->when($published, fn ($q) => $q->whereIn('status', ['approved', 'paid']), fn ($q) => $q->where('status', '!=', 'draft'))->orderByDesc('year')->orderByDesc('month')->first(['year', 'month']);

        return $latest ? [$latest->year, $latest->month] : [Biz::today()->year, Biz::today()->month];
    }

    /** @return array<int, int> */
    private function years(): array
    {
        return PayrollRun::query()->pluck('year')->push(Biz::today()->year)->unique()->sortDesc()->values()->map(fn ($y) => (int) $y)->all();
    }
}
