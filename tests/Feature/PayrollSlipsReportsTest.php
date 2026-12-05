<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Http\Controllers\PayslipController;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\Dashboard;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Payroll\Support\Pph21;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar slip, PDF, berkas bank, laporan PPh 21 dan BPJS, Slip Saya, dan dasbor penggajian. */
class PayrollSlipsReportsTest extends TestCase
{
    use RefreshDatabase;

    // Samakan dengan kelas tes lain: RefreshDatabase mengisi seeder sekali per proses oleh kelas pertama yang jalan.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role = '', string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $comp @param array<string, mixed> $attrs */
    private function employee(array $comp = [], array $attrs = [], ?User $user = null): Employee
    {
        $employee = Employee::factory()->create(['user_id' => $user?->id, 'join_date' => '2024-01-01', 'marital_status' => 'TK', 'dependents' => 0, ...$attrs]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0', ...$comp]);

        return $employee;
    }

    private function payrollRun(string $status = 'approved', int $year = 2026, int $month = 3, ?int $createdBy = null): PayrollRun
    {
        $run = PayrollRun::create(['year' => $year, 'month' => $month, 'title' => "Gaji $month/$year", 'created_by' => $createdBy]);
        PayrollCalculator::calculate($run);
        $run->update(['status' => $status]);

        return $run;
    }

    private function slip(PayrollRun $run, Employee $employee): Payslip
    {
        return $run->payslips()->where('employee_id', $employee->id)->firstOrFail();
    }

    /**
     * Baris CSV tanpa BOM; kop seragam (perusahaan, judul, periode, tanggal cetak, baris kosong) dibuang kecuali `$keepHeading`.
     *
     * @return list<list<string>>
     */
    private function csv(TestResponse $response, bool $keepHeading = false): array
    {
        $body = (string) preg_replace('/^\xEF\xBB\xBF/', '', $response->streamedContent());
        $rows = array_map(fn (string $l) => str_getcsv($l, ';', '"', '\\'), explode("\n", trim($body)));

        return ! $keepHeading && count($rows[0]) === 1 && str_starts_with($rows[3][0] ?? '', 'Dicetak') ? array_slice($rows, 5) : $rows;
    }

    public function test_report_csvs_share_one_heading_but_the_bank_file_stays_bare(): void
    {
        $this->employee();
        $run = $this->payrollRun('draft');
        PayrollCalculator::calculate($run);
        $run->update(['status' => 'approved']);
        $hr = $this->user(Access::SDM);

        $recap = $this->csv($this->actingAs($hr)->get(route('admin.payroll.runs.recap-csv', $run))->assertOk(), true);
        $this->assertSame('REKAP GAJI', $recap[1][0]);
        $this->assertStringStartsWith('Dicetak ', $recap[3][0]);
        $this->assertSame('No. induk', $recap[5][0], 'kolom dimulai setelah kop');

        $bank = $this->csv($this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.payroll.runs.bank-csv', $run))->assertOk(), true);
        $this->assertSame('No', $bank[0][0], 'berkas bank tanpa kop agar bisa diunggah ke bank');
    }

    public function test_hr_sees_the_full_payslip_with_calculation_warnings(): void
    {
        $employee = $this->employee(attrs: ['full_name' => 'Budi Santoso', 'employee_no' => 'K-001']); // tanpa NIK/NPWP: ada peringatan
        $slip = $this->slip($this->payrollRun('calculated'), $employee);

        $this->actingAs($this->user(Access::SDM))->get(route('admin.payroll.payslips.show', $slip))->assertInertia(fn (Assert $page) => $page
            ->component('admin/payroll/payslips/show')
            ->where('slip.employee_name', 'Budi Santoso')->where('slip.employee_no', 'K-001')->where('slip.tax.method', 'ter')->where('slip.tax.category', 'A')
            ->where('slip.net_pay', (int) $slip->net_pay)
            ->has('slip.earnings', 1)->has('slip.employer', 5)
            ->has('warnings', 1)->where('urls.back', route('admin.payroll.runs.show', $slip->run)));
    }

    public function test_final_slip_exposes_the_annual_recalculation(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false], ['nik' => '3201010101010001']);
        Opening::create(['employee_id' => $employee->id, 'year' => 2026, 'months' => 11, 'gross' => 110_000_000, 'deductions' => 0, 'pph21' => Pph21::ter('TK/0', 10_000_000) * 11]);
        $slip = $this->slip($this->payrollRun('approved', 2026, 12), $employee);

        $this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.payroll.payslips.show', $slip))->assertInertia(fn (Assert $page) => $page
            ->where('slip.tax.method', 'final')->where('slip.tax.gross', 120_000_000)->where('slip.tax.annual_tax', $slip->details['final']['annual_tax'])
            ->where('slip.tax.due', (int) $slip->pph21));
    }

    public function test_an_employee_sees_only_their_own_slip_and_only_after_approval(): void
    {
        $me = $this->user(Access::KARYAWAN);
        $mine = $this->employee(attrs: ['full_name' => 'Sari'], user: $me);
        $other = $this->employee(attrs: ['full_name' => 'Orang Lain']);
        $draftRun = $this->payrollRun('calculated');
        $url = fn (Payslip $p) => route('admin.payroll.payslips.show', $p);

        $this->actingAs($me)->get($url($this->slip($draftRun, $mine)))->assertNotFound();
        $this->actingAs($me)->get(route('admin.payroll.payslips.pdf', $this->slip($draftRun, $mine)))->assertNotFound();

        $draftRun->update(['status' => 'approved']);
        $this->actingAs($me)->get($url($this->slip($draftRun, $mine)))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('slip.employee_name', 'Sari')->where('warnings', [])->where('urls.back', route('admin.payroll.my-payslips.index')));
        $this->assertNotEmpty($this->slip($draftRun, $mine)->details['warnings'], 'peringatan ada di data, hanya disembunyikan dari pemilik slip');
        $this->actingAs($me)->get($url($this->slip($draftRun, $other)))->assertNotFound();
    }

    public function test_the_pdf_html_renders_and_the_route_names_the_file_after_the_employee_and_month(): void
    {
        $employee = $this->employee(attrs: ['full_name' => 'Budi Santoso', 'employee_no' => 'K-001', 'job_title' => 'Teknisi']);
        $employee->compensation->items()->create([
            'component_id' => PayrollComponent::create(['code' => 'JAB', 'name' => 'Tunjangan jabatan', 'in_wage' => true])->id, 'amount' => 1_000_000,
        ]);
        $slip = $this->slip($this->payrollRun(), $employee);

        $html = PayslipController::html($slip);
        foreach (['SLIP GAJI', 'Budi Santoso', 'K-001', 'Maret 2026', 'Tunjangan jabatan', 'GAJI BERSIH', 'rahasia', 'Iuran perusahaan'] as $text) {
            $this->assertStringContainsString($text, $html);
        }
        $this->assertStringContainsString(number_format((float) $slip->net_pay, 0, ',', '.'), $html);

        // Tanpa Chrome sungguhan: proses dipalsukan dan menulis berkas keluaran yang diminta.
        config(['services.chrome_path' => '/bin/chrome-palsu']);
        Process::fake(function (PendingProcess $process) {
            $target = collect((array) $process->command)->first(fn ($arg) => str_starts_with((string) $arg, '--print-to-pdf='));
            file_put_contents(substr((string) $target, strlen('--print-to-pdf=')), '%PDF-palsu');

            return Process::result('');
        });
        $response = $this->actingAs($this->user(Access::SDM))->get(route('admin.payroll.payslips.pdf', [$slip, 'download' => 1]));
        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('slip-K-001-2026-03.pdf', (string) $response->headers->get('Content-Disposition'));
    }

    public function test_the_bank_file_lists_only_positive_net_pay_of_an_approved_run_and_flags_missing_accounts(): void
    {
        $full = $this->employee(attrs: ['full_name' => 'Ani', 'employee_no' => 'K-001', 'bank_name' => 'BCA', 'bank_account_no' => '1234567890', 'bank_account_name' => 'Ani Wijaya']);
        $noBank = $this->employee(attrs: ['full_name' => 'Budi', 'employee_no' => 'K-002']);
        $negative = $this->employee(attrs: ['full_name' => 'Cici', 'employee_no' => 'K-003']);
        $run = PayrollRun::create(['year' => 2026, 'month' => 3, 'title' => 'Gaji Maret']);
        $run->adjustments()->create(['employee_id' => $negative->id, 'kind' => 'deduction', 'type' => 'kasbon', 'label' => 'Kasbon', 'amount' => 50_000_000]);
        PayrollCalculator::calculate($run);
        $this->assertLessThan(0, (float) $this->slip($run, $negative)->net_pay);

        $finance = $this->user(Access::KEUANGAN);
        // Belum disetujui: ditolak dengan pesan (bukan berkas).
        $this->actingAs($finance)->get(route('admin.payroll.runs.bank-csv', $run))->assertRedirect()->assertSessionHas('error');

        $run->update(['status' => 'approved']);
        $rows = $this->csv($this->actingAs($finance)->get(route('admin.payroll.runs.bank-csv', $run))->assertOk());

        $this->assertSame(['No', 'No. induk', 'Nama', 'Bank', 'No. rekening', 'Nama pemilik rekening', 'Jumlah', 'Keterangan', 'Catatan'], $rows[0]);
        $this->assertCount(3, $rows, 'kepala + dua karyawan; gaji bersih negatif tidak ikut');
        $this->assertSame(['1', 'K-001', 'Ani', 'BCA', '1234567890', 'Ani Wijaya', (string) (int) round((float) $this->slip($run, $full)->net_pay), 'Gaji Maret 2026', ''], $rows[1]);
        $this->assertSame(['2', 'K-002', 'Budi', '', '', '', (string) (int) round((float) $this->slip($run, $noBank)->net_pay), 'Gaji Maret 2026', 'Rekening belum diisi'], $rows[2]);

        $run->update(['status' => 'paid']);
        $this->actingAs($finance)->get(route('admin.payroll.runs.bank-csv', $run))->assertOk();
    }

    public function test_only_those_who_may_approve_can_download_the_bank_file(): void
    {
        $this->employee();
        $run = $this->payrollRun();

        $this->actingAs($this->user(Access::SDM))->get(route('admin.payroll.runs.bank-csv', $run))->assertForbidden();
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.runs.bank-csv', $run))->assertForbidden();
        $this->actingAs($this->user('', 'gaji.setujui'))->get(route('admin.payroll.runs.bank-csv', $run))->assertOk();
    }

    public function test_the_recap_csv_has_every_slip_column_and_refuses_an_uncalculated_period(): void
    {
        $employee = $this->employee(attrs: ['full_name' => 'Ani', 'employee_no' => 'K-001']);
        $run = $this->payrollRun('calculated');
        $hr = $this->user(Access::SDM);

        $rows = $this->csv($this->actingAs($hr)->get(route('admin.payroll.runs.recap-csv', $run))->assertOk());
        $slip = $this->slip($run, $employee);
        $this->assertCount(2, $rows);
        $header = array_flip($rows[0]);
        $this->assertSame((string) (int) $slip->net_pay, $rows[1][$header['Gaji bersih']]);
        $this->assertSame((string) (int) $slip->pph21, $rows[1][$header['PPh 21']]);
        $this->assertSame((string) (int) $slip->jkk, $rows[1][$header['JKK']]);
        $this->assertSame('Ani', $rows[1][$header['Nama']]);

        $draft = PayrollRun::create(['year' => 2026, 'month' => 4, 'title' => 'Gaji April']);
        $this->actingAs($hr)->get(route('admin.payroll.runs.recap-csv', $draft))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.runs.recap-csv', $run))->assertForbidden();
    }

    public function test_the_pph21_report_matches_the_slips_plus_the_opening_balance(): void
    {
        $ani = $this->employee(attrs: ['full_name' => 'Ani', 'nik' => '3201010101010001', 'npwp' => '01.234.567.8-901.000']);
        $budi = $this->employee(attrs: ['full_name' => 'Budi']);
        Opening::create(['employee_id' => $ani->id, 'year' => 2026, 'months' => 2, 'gross' => 20_000_000, 'deductions' => 0, 'pph21' => 100_000]);
        $march = $this->payrollRun('approved', 2026, 3);
        $april = $this->payrollRun('paid', 2026, 4);
        $this->payrollRun('calculated', 2026, 5); // belum disetujui: tidak masuk laporan
        $this->payrollRun('approved', 2025, 3); // tahun lain

        $finance = $this->user(Access::KEUANGAN);
        $gross = fn (Employee $e) => (float) $this->slip($march, $e)->taxable_gross + (float) $this->slip($april, $e)->taxable_gross;
        $tax = fn (Employee $e) => (float) $this->slip($march, $e)->pph21 + (float) $this->slip($april, $e)->pph21;

        $this->actingAs($finance)->get(route('admin.payroll.reports.pph21', ['year' => 2026]))->assertInertia(fn (Assert $page) => $page
            ->component('admin/payroll/reports/pph21')->where('year', 2026)->has('rows', 2)
            ->where('rows.0.name', 'Ani')->where('rows.0.months', 4)->where('rows.0.gross', (int) round($gross($ani) + 20_000_000))->where('rows.0.tax', (int) round($tax($ani) + 100_000))
            ->where('rows.0.is_final', false)->where('rows.0.method', 'ter')
            ->where('rows.1.name', 'Budi')->where('rows.1.months', 2)->where('rows.1.gross', (int) round($gross($budi)))
            ->where('totals.tax', (int) round($tax($ani) + 100_000 + $tax($budi))));

        $this->actingAs($finance)->get(route('admin.payroll.reports.pph21', ['year' => 2026]))->assertOk();
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.reports.pph21'))->assertForbidden();
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.reports.pph21-csv'))->assertForbidden();
    }

    public function test_the_pph21_csv_hides_nik_and_npwp_without_the_sensitive_permission_and_marks_estimates(): void
    {
        $this->employee(attrs: ['full_name' => 'Ani', 'nik' => '3201010101010001', 'npwp' => '01.234.567.8-901.000']);
        $this->payrollRun('approved', 2026, 3);
        $url = route('admin.payroll.reports.pph21-csv', ['year' => 2026]);

        $blind = $this->csv($this->actingAs($this->user(Access::KEUANGAN))->get($url)->assertOk());
        $col = array_flip($blind[0]);
        $this->assertSame('', $blind[1][$col['NIK']]);
        $this->assertSame('', $blind[1][$col['NPWP']]);
        $this->assertStringContainsString('Perkiraan', $blind[1][$col['Catatan']]);
        $this->assertStringContainsString('disembunyikan', $blind[1][$col['Catatan']]);
        $this->assertSame('3', $blind[1][$col['Masa akhir']]);

        $full = $this->csv($this->actingAs($this->user('', 'gaji.lihat', 'karyawan.data-sensitif'))->get($url)->assertOk());
        $this->assertSame('="3201010101010001"', $full[1][$col['NIK']], 'NIK 16 angka dijaga sebagai teks agar Excel tidak membuatnya notasi ilmiah');
        $this->assertSame('01.234.567.8-901.000', $full[1][$col['NPWP']]);
        $this->assertStringNotContainsString('disembunyikan', $full[1][$col['Catatan']]);
        // Perkiraan: bruto setahun = yang sudah ada saja; PPh terutang dari Pph21::finalMonth.
        $this->assertSame('TK/0', $full[1][$col['Status PTKP']]);
    }

    public function test_the_pph21_csv_takes_the_detail_from_the_final_slip_when_there_is_one(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false], ['full_name' => 'Ani', 'nik' => '3201010101010001']);
        $withheld = Pph21::ter('TK/0', 10_000_000) * 11;
        Opening::create(['employee_id' => $employee->id, 'year' => 2026, 'months' => 11, 'gross' => 110_000_000, 'deductions' => 0, 'pph21' => $withheld]);
        $slip = $this->slip($this->payrollRun('approved', 2026, 12), $employee);
        $final = $slip->details['final'];

        $url = route('admin.payroll.reports.pph21-csv', ['year' => 2026]);
        $rows = $this->csv($this->actingAs($this->user('', 'gaji.lihat', 'karyawan.data-sensitif'))->get($url)->assertOk());
        $col = array_flip($rows[0]);

        $this->assertSame((string) $final['gross'], $rows[1][$col['Penghasilan bruto']]);
        $this->assertSame((string) $final['job_cost'], $rows[1][$col['Biaya jabatan']]);
        $this->assertSame((string) $final['taxable'], $rows[1][$col['PKP']]);
        $this->assertSame((string) $final['annual_tax'], $rows[1][$col['PPh 21 terutang setahun']]);
        $this->assertSame((string) ($withheld + (int) $slip->pph21), $rows[1][$col['PPh 21 dipotong']], 'dipotong setahun = saldo awal + slip Desember = terutang');
        $this->assertSame($rows[1][$col['PPh 21 terutang setahun']], $rows[1][$col['PPh 21 dipotong']]);
        $this->assertSame('1', $rows[1][$col['Masa awal']]);
        $this->assertSame('12', $rows[1][$col['Masa akhir']]);
        $this->assertStringNotContainsString('Perkiraan', $rows[1][$col['Catatan']]);

        $this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.payroll.reports.pph21', ['year' => 2026]))
            ->assertInertia(fn (Assert $page) => $page->where('rows.0.is_final', true)->where('rows.0.method', 'final')->where('rows.0.months', 12));
    }

    public function test_the_bpjs_report_sums_the_slips_and_downloads_as_csv(): void
    {
        $ani = $this->employee(attrs: ['full_name' => 'Ani', 'employee_no' => 'K-001']);
        $budi = $this->employee(attrs: ['full_name' => 'Budi', 'employee_no' => 'K-002'], comp: ['base_salary' => 6_000_000]);
        $run = $this->payrollRun('approved', 2026, 3);
        $this->payrollRun('calculated', 2026, 4);
        $keys = ['kes_employer', 'kes_employee', 'jht_employer', 'jht_employee', 'jp_employer', 'jp_employee', 'jkk', 'jkm'];
        $sum = fn (Payslip $p): int => (int) round(collect($keys)->sum(fn ($k) => (float) $p->{$k}));
        $anis = $this->slip($run, $ani);
        $budis = $this->slip($run, $budi);
        $hr = $this->user(Access::SDM);

        $this->actingAs($hr)->get(route('admin.payroll.reports.bpjs', ['year' => 2026, 'month' => 3]))->assertInertia(fn (Assert $page) => $page
            ->component('admin/payroll/reports/bpjs')->has('rows', 2)->where('rows.0.name', 'Ani')->where('rows.0.total', $sum($anis))->where('rows.1.total', $sum($budis))
            ->where('rows.0.kes_employer', (int) $anis->kes_employer)->where('totals.total', $sum($anis) + $sum($budis))->where('totals.jkk', (int) ($anis->jkk + $budis->jkk))
            ->where('run.status', 'approved'));
        // Tanpa parameter: periode terakhir yang sudah dihitung (April, belum disetujui).
        $this->actingAs($hr)->get(route('admin.payroll.reports.bpjs'))->assertInertia(fn (Assert $page) => $page->where('month', 4)->where('run.status', 'calculated'));
        $this->actingAs($hr)->get(route('admin.payroll.reports.bpjs', ['year' => 2026, 'month' => 9]))->assertInertia(fn (Assert $page) => $page->where('rows', [])->where('run', null));

        $rows = $this->csv($this->actingAs($hr)->get(route('admin.payroll.reports.bpjs-csv', ['year' => 2026, 'month' => 3]))->assertOk());
        $this->assertCount(4, $rows, 'kepala, dua karyawan, dan baris total');
        $this->assertSame('Total disetor', $rows[0][10]);
        $this->assertSame((string) ($sum($anis) + $sum($budis)), $rows[3][10]);
        $this->assertSame((string) $sum($anis), $rows[1][10]);

        $this->actingAs($hr)->get(route('admin.payroll.reports.bpjs-csv', ['year' => 2026, 'month' => 9]))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.reports.bpjs'))->assertForbidden();
    }

    public function test_my_payslips_lists_only_my_approved_slips(): void
    {
        $me = $this->user(Access::KARYAWAN);
        $mine = $this->employee(user: $me);
        $other = $this->employee();
        $this->actingAs($me)->get(route('admin.payroll.my-payslips.index'))->assertInertia(fn (Assert $page) => $page->component('admin/payroll/my-payslips/index')->where('rows', []));

        $march = $this->payrollRun('paid', 2026, 3);
        $march->update(['pay_date' => '2026-03-28']);
        $this->payrollRun('approved', 2026, 4);
        $this->payrollRun('calculated', 2026, 5);

        $this->actingAs($me)->get(route('admin.payroll.my-payslips.index'))->assertInertia(fn (Assert $page) => $page
            ->has('rows', 2)->where('rows.0.period', 'April 2026')->where('rows.1.period', 'Maret 2026')->where('rows.1.net_pay', (int) $this->slip($march, $mine)->net_pay)
            ->where('rows.1.pay_date', '2026-03-28')->where('rows.1.paid', true)->where('rows.1.url', route('admin.payroll.payslips.show', $this->slip($march, $mine))));
        $this->assertNotSame($mine->id, $other->id);
    }

    public function test_my_payslips_needs_an_active_employee_record(): void
    {
        $this->actingAs($this->user(Access::KARYAWAN))->get(route('admin.payroll.my-payslips.index'))->assertNotFound();
        $resigned = $this->user(Access::KARYAWAN);
        $this->employee(attrs: ['status' => 'resigned'], user: $resigned);
        $this->actingAs($resigned)->get(route('admin.payroll.my-payslips.index'))->assertNotFound();
    }

    public function test_the_dashboard_lists_approvals_and_open_periods_for_those_who_may_act(): void
    {
        $this->employee();
        $finance = $this->user(Access::KEUANGAN);
        $hr = $this->user(Access::SDM);
        $this->assertSame([], Dashboard::for($this->user(Access::KARYAWAN)));
        $this->assertSame([], Dashboard::for($this->user('', 'karyawan.lihat')));

        $mine = $this->payrollRun('calculated', 2026, 2, createdBy: $finance->id);
        $this->assertSame([], Dashboard::for($finance)['tasks'] ?? [], 'periode buatan sendiri tidak menunggu persetujuannya');

        $theirs = $this->payrollRun('calculated', 2026, 3, createdBy: $hr->id);
        $draft = PayrollRun::create(['year' => 2026, 'month' => 4, 'title' => 'Gaji April', 'created_by' => $hr->id]);

        $out = Dashboard::for($finance);
        $this->assertSame([['label' => 'Periode gaji menunggu persetujuan Anda', 'count' => 1, 'url' => route('admin.payroll.runs.show', $theirs), 'tone' => 'warn']], $out['tasks']);
        $this->assertCount(1, $out['tables']);
        $table = $out['tables'][0];
        $this->assertSame('Periode gaji terakhir', $table['title']);
        $this->assertSame(['period', 'status', 'employees', 'net'], array_column($table['columns'], 'key'));
        $this->assertSame(['Gaji April', 'Gaji 3/2026', 'Gaji 2/2026'], array_column($table['rows'], 'period'));
        $this->assertSame('Sudah dihitung', $table['rows'][1]['status']);
        $this->assertSame((float) $theirs->fresh()->total_net, $table['rows'][1]['net']);
        $this->assertSame(route('admin.payroll.runs.show', $draft), $table['rows'][0]['url']);
        $this->assertNotSame($mine->id, $theirs->id);

        $hrOut = Dashboard::for($hr);
        $this->assertSame([['label' => 'Periode gaji belum dihitung', 'count' => 1, 'url' => route('admin.payroll.runs.show', $draft), 'tone' => 'info']], $hrOut['tasks']);
        $this->assertCount(1, $hrOut['tables']);

        // Hanya izin setujui: tugas ada, tabel (butuh gaji.lihat) tidak.
        $approver = Dashboard::for($this->user('', 'gaji.setujui'));
        $this->assertCount(1, $approver['tasks']);
        $this->assertArrayNotHasKey('tables', $approver);
    }
}
