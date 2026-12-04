<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Notifications\ReportAssigned;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Aturan model laporan servis (alur layarnya diuji di FieldServiceScreensTest). */
class ServiceReportTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(FieldServiceServiceProvider::class);
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    public function test_new_report_gets_unique_dispatch_number_and_creator(): void
    {
        $admin = $this->user('service_admin');
        $this->actingAs($admin);
        $a = ServiceReport::factory()->create();
        $b = ServiceReport::factory()->create();

        $this->assertMatchesRegularExpression('/^\d{8}-\d{6}-\d{3}$/', $a->dispatch_no);
        $this->assertNotSame($a->dispatch_no, $b->dispatch_no);
        $this->assertSame('open', $a->fresh()->status);
        $this->assertSame($admin->id, $a->created_by);
    }

    public function test_assigning_moves_open_report_to_progress_logs_it_and_emails_technician(): void
    {
        Notification::fake();
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create();

        $report->assignTo($tech, $admin);

        $report->refresh();
        $this->assertSame($tech->id, $report->technician_id);
        $this->assertSame('progress', $report->status);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        Notification::assertSentTo($tech, ReportAssigned::class);
    }

    public function test_only_active_accounts_with_the_work_permission_are_technicians(): void
    {
        $tech = $this->user('technician');
        $inactive = $this->userWith('technician', false);
        $editor = $this->user('editor');
        $admin = $this->user('service_admin');

        $ids = User::technicians()->pluck('id')->all();

        $this->assertContains($tech->id, $ids);
        $this->assertNotContains($inactive->id, $ids);
        $this->assertNotContains($editor->id, $ids);
        $this->assertNotContains($admin->id, $ids);
    }

    public function test_technician_finishing_a_report_is_logged_with_the_completion_time(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'progress']);

        $report->fill(['action_taken' => 'PSU diganti.']);
        $report->moveTo('done', $tech, 'Ringkasan: Ganti PSU');

        $report->refresh();
        $this->assertSame('done', $report->status);
        $this->assertNotNull($report->completed_at);
        $this->assertSame('PSU diganti.', $report->action_taken);
        $this->assertStringContainsString('Ganti PSU', $report->logs()->first()->note);
    }

    public function test_only_service_admins_can_reopen_a_done_report_and_it_resets_the_completion(): void
    {
        $admin = $this->user('service_admin');
        $report = ServiceReport::factory()->create(['status' => 'done', 'completed_at' => now()]);

        $report->reopen($admin, 'Foto kurang');

        $report->refresh();
        $this->assertSame('progress', $report->status);
        $this->assertNull($report->completed_at);
        $this->assertSame('Dibuka kembali: Foto kurang', $report->logs()->first()->note);
    }

    public function test_reopen_is_refused_for_technicians_and_for_reports_not_done(): void
    {
        $tech = $this->user('technician');
        $done = ServiceReport::factory()->create(['status' => 'done']);
        $open = ServiceReport::factory()->create();

        foreach ([[$open, $this->user('service_admin')], [$done, $tech]] as [$report, $by]) {
            try {
                $report->reopen($by, 'x');
                $this->fail('Seharusnya ditolak.');
            } catch (DomainException $e) {
                $this->assertSame('Laporan tidak bisa dibuka kembali.', $e->getMessage());
            }
        }
        $this->assertSame('done', $done->fresh()->status);
    }

    public function test_the_row_scope_follows_the_role(): void
    {
        $tech = $this->user('technician');
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create();

        $this->assertEqualsCanonicalizing([$mine->id, $other->id], ServiceReport::visibleTo($this->user('admin'))->pluck('id')->all());
        $this->assertSame([$mine->id], ServiceReport::visibleTo($tech)->pluck('id')->all());
        $this->assertSame([], ServiceReport::visibleTo($this->user('finance_maker'))->pluck('id')->all());
    }
}
