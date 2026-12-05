<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Payroll\Support\Pph21;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Keluaran pajak PPh 21: ringkasan bukti potong tahunan (A1, PDF) dan rekap SPT Masa bulanan (layar dan CSV). */
class PayrollTaxOutputsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private const NIK = '3201010101010001';

    private const NPWP = '01.234.567.8-901.000';

    /** HTML terakhir yang dikirim ke Chrome palsu. */
    private string $printed = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        config(['services.chrome_path' => '/bin/chrome-palsu']);
        // Tanpa Chrome sungguhan: proses dipalsukan, HTML yang akan dicetak disimpan untuk diperiksa, dan berkas PDF palsu ditulis.
        Process::fake(function (PendingProcess $process) {
            $args = collect((array) $process->command);
            $target = $args->first(fn ($a) => str_starts_with((string) $a, '--print-to-pdf='));
            $this->printed = (string) file_get_contents(substr((string) $args->last(), strlen('file://')));
            file_put_contents(substr((string) $target, strlen('--print-to-pdf=')), '%PDF-palsu');

            return Process::result('');
        });
    }

    private function user(string $role = '', string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $comp @param array<string, mixed> $attrs */
    private function employee(array $comp = [], array $attrs = []): Employee
    {
        $employee = Employee::factory()->create(['join_date' => '2024-01-01', 'marital_status' => 'TK', 'dependents' => 0, 'full_name' => 'Ani Wijaya', 'nik' => self::NIK, 'npwp' => self::NPWP, ...$attrs]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0', ...$comp]);

        return $employee;
    }

    private function payrollRun(string $status, int $month, int $year = 2026): PayrollRun
    {
        $run = PayrollRun::create(['year' => $year, 'month' => $month, 'title' => "Gaji $month/$year"]);
        PayrollCalculator::calculate($run);
        $run->update(['status' => $status]);

        return $run;
    }

    private function slip(PayrollRun $run, Employee $employee): Payslip
    {
        return $run->payslips()->where('employee_id', $employee->id)->firstOrFail();
    }

    private function a1(User $user, Employee $employee, int $year = 2026): TestResponse
    {
        return $this->actingAs($user)->get(route('admin.payroll.reports.pph21-a1', [$employee->id, 'year' => $year]));
    }

    /** @return list<list<string>> */
    private function csv(TestResponse $response): array
    {
        $body = (string) preg_replace('/^\xEF\xBB\xBF/', '', $response->streamedContent());

        return array_map(fn (string $l) => str_getcsv($l, ';', '"', '\\'), explode("\n", trim($body)));
    }

    /** Karyawan dengan slip Desember (masa pajak terakhir) yang dihitung sistem. */
    private function finalYear(): array
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false]);
        Opening::create(['employee_id' => $employee->id, 'year' => 2026, 'months' => 11, 'gross' => 110_000_000, 'deductions' => 0, 'pph21' => Pph21::ter('TK/0', 10_000_000) * 11]);

        return [$employee, $this->slip($this->payrollRun('approved', 12), $employee)];
    }

    public function test_the_a1_summary_of_a_final_year_matches_the_final_slip(): void
    {
        Setting::put([...Setting::get(), 'company_name' => 'PT Uji Pajak', 'company_npwp' => '01.000.000.0-000.000']);
        [$employee, $slip] = $this->finalYear();
        $f = $slip->details['final'];

        $response = $this->a1($this->user('', 'gaji.lihat', 'karyawan.data-sensitif'), $employee)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString('ringkasan-bukti-potong-pph21-2026-', (string) $response->headers->get('Content-Disposition'));

        foreach ([
            'RINGKASAN BUKTI POTONG PPh 21', 'Ani Wijaya', 'PT Uji Pajak', '01.000.000.0-000.000', self::NIK, self::NPWP, 'TK/0', '21-100-01', '01 - 12',
            Money::rp($f['gross']), Money::rp($f['job_cost']), Money::rp($f['net']), Money::rp($f['ptkp']), Money::rp($f['taxable']), Money::rp($f['annual_tax']),
            Money::rp($f['withheld']), Money::rp($f['due']), 'bukan Bukti Pemotongan', 'Coretax',
        ] as $text) {
            $this->assertStringContainsString($text, $this->printed);
        }
        $this->assertSame(120_000_000, $f['gross']);
        $this->assertStringNotContainsString('PERKIRAAN', $this->printed, 'tahun yang sudah final bukan perkiraan');
    }

    public function test_a_year_without_a_final_slip_is_marked_as_an_estimate(): void
    {
        $employee = $this->employee();
        $this->payrollRun('approved', 3);
        $this->payrollRun('paid', 4);
        $this->payrollRun('calculated', 5); // belum disetujui: tidak ikut

        $this->a1($this->user('', 'gaji.lihat'), $employee)->assertOk();

        $gross = (int) round((float) Payslip::where('employee_id', $employee->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->sum('taxable_gross'));
        $tax = (int) round((float) Payslip::where('employee_id', $employee->id)->whereHas('run', fn ($q) => $q->whereIn('status', ['approved', 'paid']))->sum('pph21'));
        $estimate = Pph21::finalMonth('TK/0', $gross, 0, 2, $tax);
        $this->assertStringContainsString('PERKIRAAN', $this->printed);
        $this->assertStringContainsString('(perkiraan)', $this->printed);
        $this->assertStringContainsString(Money::rp($estimate['gross']), $this->printed);
        $this->assertStringContainsString(Money::rp($estimate['annual_tax']), $this->printed);
        $this->assertStringContainsString('03 - 04', $this->printed, 'masa perolehan dari slip pertama sampai terakhir yang disetujui');
    }

    public function test_nik_and_npwp_are_masked_without_the_sensitive_permission(): void
    {
        [$employee] = $this->finalYear();

        $this->a1($this->user(Access::KEUANGAN), $employee)->assertOk(); // Keuangan boleh gaji.lihat tetapi tidak melihat daftar karyawan: tetap 200
        $this->assertStringNotContainsString(self::NIK, $this->printed);
        $this->assertStringNotContainsString(self::NPWP, $this->printed);
        $this->assertStringContainsString('Disamarkan', $this->printed);

        $this->a1($this->user(Access::SDM), $employee)->assertOk();
        $this->assertStringContainsString(self::NIK, $this->printed);
        $this->assertStringContainsString(self::NPWP, $this->printed);
    }

    public function test_a1_needs_the_payroll_view_permission_and_some_approved_data(): void
    {
        $employee = $this->employee();
        $this->payrollRun('calculated', 3);
        $other = $this->employee(attrs: ['full_name' => 'Tanpa Slip']);

        $this->a1($this->user(Access::KARYAWAN), $employee)->assertForbidden();
        $this->a1($this->user(Access::KEUANGAN), $employee)->assertNotFound(); // hanya periode yang belum disetujui
        $this->a1($this->user(Access::KEUANGAN), $other)->assertNotFound();
        $this->a1($this->user(Access::KEUANGAN), $employee, 2025)->assertNotFound();
    }

    public function test_the_pph21_report_links_each_row_to_its_a1(): void
    {
        $employee = $this->employee();
        $this->payrollRun('approved', 3);

        $this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.payroll.reports.pph21', ['year' => 2026]))->assertInertia(fn (Assert $page) => $page
            ->where('rows.0.a1', route('admin.payroll.reports.pph21-a1', [$employee->id, 'year' => 2026]))->where('urls.sptMasa', route('admin.payroll.reports.spt-masa')));
    }

    public function test_the_spt_masa_page_and_csv_match_the_approved_slips_only(): void
    {
        $ani = $this->employee();
        $budi = $this->employee(['base_salary' => 6_000_000], ['full_name' => 'Budi', 'nik' => null, 'npwp' => null]);
        $run = $this->payrollRun('approved', 3);
        $this->payrollRun('calculated', 4);
        $anis = $this->slip($run, $ani);
        $budis = $this->slip($run, $budi);
        $gross = (int) round((float) $anis->taxable_gross) + (int) round((float) $budis->taxable_gross);
        $tax = (int) round((float) $anis->pph21) + (int) round((float) $budis->pph21);
        $sdm = $this->user(Access::SDM);

        $this->actingAs($sdm)->get(route('admin.payroll.reports.spt-masa', ['year' => 2026, 'month' => 3]))->assertInertia(fn (Assert $page) => $page
            ->component('admin/payroll/reports/spt-masa')->where('sensitive', true)->where('run.status', 'approved')->has('rows', 2)
            ->where('rows.0.name', 'Ani Wijaya')->where('rows.0.tax_id', self::NPWP)->where('rows.0.gross', (int) round((float) $anis->taxable_gross))->where('rows.0.method', 'ter')
            ->where('rows.0.ter_rate', $anis->details['ter_rate'])->where('rows.0.tax', (int) round((float) $anis->pph21))->where('rows.1.tax_id', null)
            ->where('summary', ['recipients' => 2, 'gross' => $gross, 'tax' => $tax])->where('deadlines.pay', '15 April 2026')->where('deadlines.file', '20 April 2026'));

        // Tanpa parameter: periode terakhir yang sudah disetujui (Maret), bukan April yang baru dihitung.
        $this->actingAs($sdm)->get(route('admin.payroll.reports.spt-masa'))->assertInertia(fn (Assert $page) => $page->where('month', 3));

        $rows = $this->csv($this->actingAs($sdm)->get(route('admin.payroll.reports.spt-masa-csv', ['year' => 2026, 'month' => 3]))->assertOk());
        $this->assertSame('PT Kanda Medical Solutions Indonesia', $rows[0][0]);
        $this->assertSame('REKAP SPT MASA PPH 21', $rows[1][0]);
        $this->assertSame('Maret 2026', $rows[2][0]);
        $this->assertStringStartsWith('Dicetak ', $rows[3][0]);
        $this->assertSame(['NPWP/NIK', 'Nama', 'Kode objek pajak', 'Penghasilan bruto', 'PPh 21 dipotong', 'Status PTKP', 'Metode', 'Tarif TER (%)', 'Catatan'], $rows[5]);
        $this->assertCount(9, $rows, 'kop, kolom, dua penerima, dan baris total');
        $this->assertSame([self::NPWP, 'Ani Wijaya', '21-100-01', (string) (int) round((float) $anis->taxable_gross), (string) (int) round((float) $anis->pph21), 'TK/0', 'TER'], array_slice($rows[6], 0, 7));
        $this->assertSame('', $rows[7][0], 'NIK/NPWP kosong di data karyawan');
        $this->assertSame(['', 'Total 2 penerima', '', (string) $gross, (string) $tax], array_slice($rows[8], 0, 5));

        // Tanpa izin data sensitif: identitas dikosongkan di layar dan CSV, dengan catatan.
        $finance = $this->user(Access::KEUANGAN);
        $this->actingAs($finance)->get(route('admin.payroll.reports.spt-masa', ['year' => 2026, 'month' => 3]))->assertInertia(fn (Assert $page) => $page->where('sensitive', false)->where('rows.0.tax_id', null));
        $blind = $this->csv($this->actingAs($finance)->get(route('admin.payroll.reports.spt-masa-csv', ['year' => 2026, 'month' => 3]))->assertOk());
        $this->assertSame('', $blind[6][0]);
        $this->assertStringContainsString('disembunyikan', $blind[6][8]);
    }

    public function test_the_spt_masa_refuses_a_month_without_an_approved_period(): void
    {
        $this->employee();
        $this->payrollRun('calculated', 4);
        $hr = $this->user(Access::SDM);

        $this->actingAs($hr)->get(route('admin.payroll.reports.spt-masa', ['year' => 2026, 'month' => 4]))->assertInertia(fn (Assert $page) => $page
            ->where('run', null)->where('rows', [])->where('summary.recipients', 0));
        $this->actingAs($hr)->get(route('admin.payroll.reports.spt-masa', ['year' => 2026, 'month' => 9]))->assertInertia(fn (Assert $page) => $page->where('run', null)->where('rows', []));
        $this->actingAs($hr)->get(route('admin.payroll.reports.spt-masa-csv', ['year' => 2026, 'month' => 4]))->assertRedirect()->assertSessionHas('error');
        $this->actingAs($hr)->get(route('admin.payroll.reports.spt-masa-csv', ['year' => 2026, 'month' => 9]))->assertRedirect()->assertSessionHas('error');
    }

    public function test_the_spt_masa_marks_the_last_tax_period_as_such(): void
    {
        [, $slip] = $this->finalYear();

        $rows = $this->csv($this->actingAs($this->user(Access::SDM))->get(route('admin.payroll.reports.spt-masa-csv', ['year' => 2026, 'month' => 12]))->assertOk());
        $this->assertSame((string) (int) $slip->pph21, $rows[6][4]);
        $this->assertSame('Tarif Pasal 17 (masa pajak terakhir)', $rows[6][6]);
        $this->assertSame('', $rows[6][7]);
        $this->assertStringContainsString('Masa pajak terakhir', $rows[6][8]);
    }

    public function test_the_tax_outputs_are_closed_to_ordinary_employees(): void
    {
        $employee = $this->employee();
        $this->payrollRun('approved', 3);
        $me = $this->user(Access::KARYAWAN);

        foreach (['admin.payroll.reports.spt-masa', 'admin.payroll.reports.spt-masa-csv'] as $name) {
            $this->actingAs($me)->get(route($name, ['year' => 2026, 'month' => 3]))->assertForbidden();
        }
        $this->a1($me, $employee)->assertForbidden();
    }

    public function test_the_a1_html_is_black_and_white_on_every_letterhead(): void
    {
        [$employee] = $this->finalYear();

        foreach (['klasik', 'resmi', 'berbingkai', 'minimal'] as $template) {
            Setting::put([...Setting::get(), 'pdf_template' => $template]);
            $this->a1($this->user(Access::SDM), $employee)->assertOk();
            $this->assertStringContainsString('Ani Wijaya', $this->printed);
            $this->assertDoesNotMatchRegularExpression('/#(b83336|e06a1a|367a2f|c4500f|f3f1ee)/i', $this->printed, "kop $template hitam putih");
        }
    }

    public function test_the_company_npwp_setting_is_validated_and_saved(): void
    {
        $admin = $this->user(Access::ADMIN_SISTEM);
        $base = ['company_name' => 'PT KMS', 'email' => 'kms@example.test', 'hero_title' => ['id' => 'Judul']];

        $this->actingAs($admin)->put('/admin/site-settings', [...$base, 'company_npwp' => '12345'])->assertSessionHasErrors('company_npwp');
        foreach (['01.234.567.8-901.000', '012345678901000', '0123456789012345'] as $valid) {
            $this->actingAs($admin)->put('/admin/site-settings', [...$base, 'company_npwp' => $valid])->assertSessionHasNoErrors();
            $this->assertSame($valid, Setting::get()['company_npwp']);
        }
        $this->actingAs($admin)->get('/admin/site-settings')->assertInertia(fn (Assert $page) => $page->where('settings.company_npwp', '0123456789012345'));
        // Kosong boleh (belum punya/diisi nanti).
        $this->actingAs($admin)->put('/admin/site-settings', [...$base, 'company_npwp' => ''])->assertSessionHasNoErrors();
    }
}
