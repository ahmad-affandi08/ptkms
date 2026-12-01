<?php

namespace Tests\Feature;

use App\Filament\Resources\ServiceReportResource\Pages\EditServiceReport;
use App\Models\ServiceReport;
use App\Models\User;
use App\Support\ServiceReportPdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class ServiceReportPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function requireChrome(): void
    {
        $finder = new ExecutableFinder;
        $found = config('services.chrome_path') ?: collect(['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'])->first(fn ($n) => $finder->find($n));
        if (! $found || ! $finder->find('pdfunite') || ! $finder->find('pdfinfo')) {
            $this->markTestSkipped('Butuh Chrome, pdfunite dan pdfinfo untuk mencetak PDF.');
        }
    }

    private function pages(string $pdf): int
    {
        $file = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, $pdf);
        $info = Process::run(['pdfinfo', $file])->output();
        unlink($file);
        preg_match('/Pages:\s+(\d+)/', $info, $m);

        return (int) ($m[1] ?? 0);
    }

    public function test_report_prints_to_a_two_page_pdf_for_admin_and_download_flag_sets_attachment(): void
    {
        $this->requireChrome();
        $report = ServiceReport::factory()->create(['details' => ['carried_by' => 'Andi', 'job_info' => ['repair']]]);

        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));
        $inline = $this->get(route('service-reports.pdf', $report))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $inline->getContent());
        $this->assertSame(2, $this->pages($inline->getContent()));
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));

        $download = $this->get(route('service-reports.pdf', ['report' => $report, 'download' => 1]))->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString("Service Report {$report->dispatch_no}.pdf", $download->headers->get('Content-Disposition'));
    }

    public function test_pdf_is_made_when_home_is_not_writable_like_inside_php_fpm(): void
    {
        $this->requireChrome();
        // Di PHP-FPM, HOME = /var/www (tidak bisa ditulis): crash handler Chrome gagal start dan Chrome mati (SIGTRAP).
        $before = getenv('HOME');
        putenv('HOME=/nonexistent/fpm');

        try {
            $pdf = (new ServiceReportPdf(ServiceReport::factory()->create()))->render();
        } finally {
            putenv($before === false ? 'HOME' : "HOME={$before}");
        }

        $this->assertSame(2, $this->pages($pdf));
    }

    public function test_pdf_attachments_are_appended_after_the_report(): void
    {
        $this->requireChrome();
        $source = ServiceReport::factory()->create();
        $twoPages = (new ServiceReportPdf($source))->render();
        $file = tempnam(sys_get_temp_dir(), 'att').'.pdf';
        file_put_contents($file, $twoPages);

        $report = ServiceReport::factory()->create();
        $report->addMedia($file)->preservingOriginal()->toMediaCollection('attachments');

        $this->assertSame(4, $this->pages((new ServiceReportPdf($report->fresh()))->render()));
        unlink($file);
    }

    public function test_access_follows_the_same_rules_as_the_panel(): void
    {
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create();

        $this->get(route('service-reports.pdf', $mine))->assertRedirect('/admin/login');

        $this->actingAs($this->user(User::ROLE_EDITOR))->get(route('service-reports.pdf', $mine))->assertForbidden();

        $this->actingAs($tech)->get(route('service-reports.pdf', $other))->assertNotFound();
    }

    public function test_technician_can_print_own_report(): void
    {
        $this->requireChrome();
        $tech = $this->user(User::ROLE_TECHNICIAN);
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);

        $this->actingAs($tech)->get(route('service-reports.pdf', $mine))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_only_png_signatures_are_accepted(): void
    {
        $report = ServiceReport::factory()->create();
        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));

        Livewire::test(EditServiceReport::class, ['record' => $report->id])
            ->fillForm(['details.carried_signature' => 'javascript:alert(1)'])
            ->call('save')
            ->assertHasFormErrors(['details.carried_signature']);

        Livewire::test(EditServiceReport::class, ['record' => $report->id])
            ->fillForm(['details.carried_signature' => 'data:image/png;base64,iVBORw0KGgo='])
            ->call('save')
            ->assertHasNoFormErrors();
    }
}
