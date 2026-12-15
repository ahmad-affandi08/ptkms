<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Tests\TestCase;

/** Laporan diunduh sebagai Excel (angka asli, bukan teks) dan PDF berkop; rekap servis dibatasi pengelola servis. */
class ReportExportTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** @return list<list<mixed>> isi sel xlsx dari respons unduhan */
    private function sheet(string $bytes): array
    {
        $path = tempnam(sys_get_temp_dir(), 'xlsx');
        file_put_contents($path, $bytes);
        $rows = IOFactory::load($path)->getActiveSheet()->toArray(null, true, false);
        unlink($path);

        return $rows;
    }

    public function test_receivables_aging_downloads_as_excel_with_real_numbers(): void
    {
        $customer = Customer::create(['name' => 'RS Contoh', 'status' => 'active']);
        Invoice::create(['customer_id' => $customer->id, 'invoice_date' => today()->subDays(60), 'due_date' => today()->subDays(10), 'total' => 1500000, 'subtotal' => 1500000, 'status' => 'issued']);
        $this->actingAs(User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]));

        $response = $this->get(route('admin.sales.receivables-aging.index', ['format' => 'xlsx']))->assertOk()->assertDownload();
        $response->assertHeader('content-type', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        $cells = collect($this->sheet($response->getContent()))->flatten()->all();

        $this->assertContains('UMUR PIUTANG USAHA', $cells);
        $this->assertContains('RS Contoh', $cells);
        $this->assertContains(1500000.0, array_map(fn ($c) => is_numeric($c) ? (float) $c : $c, $cells)); // angka asli, bukan teks "1.500.000"
        $this->assertSame('RS Contoh', $this->get(route('admin.sales.receivables-aging.index'))->viewData('page')['props']['rows'][0]['name']);
    }

    public function test_the_pdf_is_the_letterhead_report_and_payables_aging_exports_too(): void
    {
        config(['services.chrome_path' => '/bin/chrome-palsu']);
        $printed = '';
        Process::fake(function (PendingProcess $process) use (&$printed) {
            $args = collect((array) $process->command);
            $printed = (string) file_get_contents(substr((string) $args->last(), strlen('file://')));
            file_put_contents(substr((string) $args->first(fn ($a) => str_starts_with((string) $a, '--print-to-pdf=')), strlen('--print-to-pdf=')), '%PDF-palsu');

            return Process::result('');
        });
        $this->actingAs(User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]));

        $this->get(route('admin.purchasing.payables-aging', ['format' => 'pdf']))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->assertStringContainsString('UMUR UTANG USAHA', $printed);
        $this->get(route('admin.purchasing.payables-aging', ['format' => 'xlsx']))->assertOk()->assertDownload();
        $this->get(route('admin.purchasing.payables-aging', ['format' => 'docx']))->assertOk()->assertHeaderMissing('content-disposition'); // format tak dikenal: tampil biasa
    }

    public function test_the_service_recap_counts_per_technician_and_is_for_service_managers_only(): void
    {
        $tech = User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true, 'name' => 'Pak Teknisi']);
        ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'done', 'opened_at' => today()->startOfMonth(), 'completed_at' => today()->startOfMonth()->addDays(2)]);
        ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'progress', 'opened_at' => today()->startOfMonth()]);
        ServiceReport::factory()->create(['technician_id' => null, 'status' => 'open', 'opened_at' => today()->startOfMonth()]);

        $this->actingAs($tech)->get(route('admin.field-service.service-reports.recap'))->assertForbidden();

        $this->actingAs(User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]));
        $this->get(route('admin.field-service.service-reports.recap'))->assertInertia(fn ($p) => $p->where('rows.0.name', 'Pak Teknisi')->where('rows.0.total', 2)->where('rows.0.done', 1)->where('rows.0.avg_days', 2)->where('rows.1.name', 'Belum ditugaskan')->where('totals.total', 3));

        $cells = collect($this->sheet($this->get(route('admin.field-service.service-reports.recap', ['format' => 'xlsx']))->assertOk()->getContent()))->flatten()->all();
        $this->assertContains('Pak Teknisi', $cells);
    }
}
