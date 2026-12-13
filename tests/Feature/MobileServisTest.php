<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\ServiceReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Servis di aplikasi mobile (/m/servis): daftar tugas, layar laporan berlangkah, mulai, simpan draf, foto, tanda tangan, dan selesai. */
class MobileServisTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** PNG 1x1 yang sah sebagai tanda tangan. */
    private const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        // Beranda (area lain) mendaftarkan rute ini; props bersama admin membutuhkannya, jadi sediakan pengganti bila belum ada.
        if (! Route::has('admin.mobile.home')) {
            Route::get('/admin/m-stub-home', fn () => 'ok')->name('admin.mobile.home');
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function technician(): User
    {
        return $this->userWith('technician');
    }

    /** @param array<string, mixed> $attributes */
    private function report(User $technician, array $attributes = []): ServiceReport
    {
        return ServiceReport::factory()->create(['technician_id' => $technician->id, 'status' => 'progress', ...$attributes]);
    }

    private function url(string $name, mixed ...$params): string
    {
        return route("admin.mobile.servis.{$name}", $params);
    }

    /** @return array<string, mixed> */
    private function draft(array $details = [], string $action = 'Kabel diganti.'): array
    {
        return ['action_taken' => $action, 'details' => ['service_description' => 'Layar berkedip.', ...$details]];
    }

    // --- Daftar ---------------------------------------------------------------------------------------------------

    public function test_technician_list_is_limited_to_own_assignments_and_tabs(): void
    {
        $me = $this->technician();
        $other = $this->technician();
        $mine = $this->report($me);
        $this->report($other);
        $done = $this->report($me, ['status' => 'done', 'completed_at' => now()]);

        $this->actingAs($me)->get($this->url('index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/servis/index')
            ->where('tab', 'aktif')
            ->has('reports', 1)
            ->where('reports.0.id', $mine->id)
            ->where('reports.0.urgent', true)
            ->where('reports.0.technician', null)
            ->where('counts.aktif', 1)
            ->where('reports.0.maps_url', fn (string $u) => str_starts_with($u, 'https://www.google.com/maps/search/?api=1&query=')));

        $this->actingAs($me)->get($this->url('index', tab: 'selesai'))->assertInertia(fn (Assert $page) => $page
            ->where('tab', 'selesai')->has('reports', 1)->where('reports.0.id', $done->id)->where('reports.0.urgent', false));
    }

    public function test_manager_sees_all_reports_with_technician_names(): void
    {
        $tech = $this->technician();
        $this->report($tech);
        $this->report($this->technician(), ['status' => 'open']);

        $this->actingAs($this->userWith('service_admin'))->get($this->url('index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->has('reports', 2)->where('counts.aktif', 2)->where('reports.0.technician', $tech->name)->where('reports.0.urgent', false));
    }

    public function test_user_without_service_permission_is_forbidden(): void
    {
        $report = $this->report($this->technician());
        $outsider = $this->userWith('editor');

        $this->actingAs($outsider)->get($this->url('index'))->assertForbidden();
        $this->actingAs($outsider)->get($this->url('show', $report->id))->assertForbidden();
        $this->actingAs($outsider)->put($this->url('update', $report->id), $this->draft())->assertForbidden();
    }

    // --- Layar laporan --------------------------------------------------------------------------------------------

    public function test_show_returns_report_for_assigned_technician_and_404_for_others(): void
    {
        $me = $this->technician();
        $report = $this->report($me, ['customer_phone' => '0812 3456 789']);

        $this->actingAs($me)->get($this->url('show', $report->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/servis/show')
            ->where('report.id', $report->id)
            ->where('report.phone_href', 'tel:08123456789')
            ->where('report.base', null)
            ->where('urls.finish', $this->url('finish', $report->id)));

        $stranger = $this->technician();
        $this->actingAs($stranger)->get($this->url('show', $report->id))->assertNotFound();
        $this->actingAs($stranger)->put($this->url('update', $report->id), $this->draft())->assertNotFound();
        $this->actingAs($stranger)->post($this->url('start', $report->id))->assertNotFound();
        $this->actingAs($stranger)->post($this->url('finish', $report->id))->assertNotFound();
        $this->actingAs($stranger)->post(route('admin.field-service.service-reports.media.store', $report->id), [
            'collection' => 'before', 'files' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertNotFound();
    }

    public function test_manager_payload_carries_request_data_for_validation(): void
    {
        $report = $this->report($this->technician());

        $this->actingAs($this->userWith('service_admin'))->get($this->url('show', $report->id))->assertInertia(fn (Assert $page) => $page
            ->where('report.base.customer_name', $report->customer_name)->where('report.base.complaint', $report->complaint));
    }

    // --- Aksi -----------------------------------------------------------------------------------------------------

    public function test_start_moves_new_report_to_progress_once(): void
    {
        $me = $this->technician();
        $report = $this->report($me, ['status' => 'open']);

        $this->actingAs($me)->post($this->url('start', $report->id))->assertRedirect()->assertSessionHas('success');
        $this->assertSame('progress', $report->fresh()->status);
        $this->assertSame(1, $report->logs()->where('to_status', 'progress')->count());

        $this->actingAs($me)->post($this->url('start', $report->id))->assertSessionHas('error');
        $this->assertSame(1, $report->logs()->count());
    }

    public function test_update_saves_draft_and_keeps_other_details(): void
    {
        $me = $this->technician();
        $report = $this->report($me, ['details' => ['job_info' => ['repair'], 'department' => 'ICU', 'conclusion' => 'Lama']]);

        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft([
            'conclusion' => 'Normal.',
            'spareparts' => [['qty' => '1', 'part_no' => 'P-1', 'description' => 'Kabel EKG', 'status' => 'Implemented']],
            'device_rows' => [['work_start' => '09:30', 'work_finish' => '11:10']],
        ]))->assertRedirect()->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame('Kabel diganti.', $report->action_taken);
        $this->assertSame('Normal.', $report->details['conclusion']);
        $this->assertSame('Layar berkedip.', $report->details['service_description']);
        $this->assertSame('Kabel EKG', $report->details['spareparts'][0]['description']);
        $this->assertSame('11:10', $report->details['device_rows'][0]['work_finish']);
        $this->assertSame(['repair'], $report->details['job_info']);
        $this->assertSame('ICU', $report->details['department']);
    }

    public function test_technician_cannot_change_request_data_but_manager_can_save_with_base(): void
    {
        $me = $this->technician();
        $report = $this->report($me, ['customer_name' => 'RS Asli']);

        $this->actingAs($me)->put($this->url('update', $report->id), [...$this->draft(), 'customer_name' => 'Diganti'])->assertRedirect();
        $this->assertSame('RS Asli', $report->fresh()->customer_name);

        $manager = $this->userWith('service_admin');
        $this->actingAs($manager)->put($this->url('update', $report->id), $this->draft())->assertSessionHasErrors('customer_name');

        $base = [
            'opened_at' => $report->opened_at->format('Y-m-d H:i:s'), 'customer_name' => 'RS Asli', 'device_name' => $report->device_name,
            'complaint' => $report->complaint,
        ];
        $this->actingAs($manager)->put($this->url('update', $report->id), [...$base, ...$this->draft()])->assertSessionHasNoErrors();
        $this->assertSame('Kabel diganti.', $report->fresh()->action_taken);
    }

    public function test_invalid_sparepart_is_rejected_by_the_same_rules(): void
    {
        $me = $this->technician();
        $report = $this->report($me);

        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft(['spareparts' => [['qty' => '1', 'description' => '']]]))
            ->assertSessionHasErrors('details.spareparts.0.description');
    }

    public function test_photos_use_the_desktop_upload_endpoint_and_appear_on_the_screen(): void
    {
        $me = $this->technician();
        $report = $this->report($me);

        $this->actingAs($me)->post(route('admin.field-service.service-reports.media.store', $report->id), [
            'collection' => 'before', 'files' => [UploadedFile::fake()->image('a.jpg', 200, 200)],
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertCount(1, $report->fresh()->getMedia('before'));

        $this->actingAs($me)->get($this->url('show', $report->id))->assertInertia(fn (Assert $page) => $page
            ->has('report.media.before', 1)->where('report.media.before.0.delete_url', fn (string $u) => str_contains($u, '/media/')));
    }

    public function test_signature_is_saved_and_finish_requires_it(): void
    {
        $me = $this->technician();
        $report = $this->report($me);

        // Tanpa tanda tangan: ditolak sebelum menyentuh status.
        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft());
        $this->actingAs($me)->post($this->url('finish', $report->id))->assertSessionHas('error');
        $this->assertSame('progress', $report->fresh()->status);

        // Tanda tangan bukan PNG ditolak oleh aturan yang sama dengan desktop.
        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft(['approved_signature' => 'data:text/html;base64,AAAA']))
            ->assertSessionHasErrors('details.approved_signature');

        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft(['approved_by' => 'Ns. Dewi', 'approved_signature' => self::SIGNATURE, 'carried_by' => $me->name, 'carried_signature' => self::SIGNATURE]))
            ->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame(self::SIGNATURE, $report->details['approved_signature']);
        $this->assertSame('Ns. Dewi', $report->details['approved_by']);
        $this->assertSame(self::SIGNATURE, $report->details['carried_signature']);
    }

    public function test_finish_requires_action_taken_then_locks_the_report(): void
    {
        $me = $this->technician();
        $report = $this->report($me);
        $signed = ['approved_by' => 'Ns. Dewi', 'approved_signature' => self::SIGNATURE];

        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft($signed, ''));
        $this->actingAs($me)->post($this->url('finish', $report->id))->assertSessionHasErrors('action_taken');
        $this->assertSame('progress', $report->fresh()->status);

        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft($signed));
        $this->actingAs($me)->post($this->url('finish', $report->id))->assertRedirect()->assertSessionHas('success');

        $report->refresh();
        $this->assertSame('done', $report->status);
        $this->assertNotNull($report->completed_at);
        $this->assertStringContainsString('Layar berkedip.', (string) $report->logs()->first()->note);

        // Terkunci: tidak bisa diubah, dimulai, diselesaikan lagi, atau diberi foto.
        $this->actingAs($me)->put($this->url('update', $report->id), $this->draft([], 'Ubah'))->assertForbidden();
        $this->actingAs($me)->post($this->url('start', $report->id))->assertForbidden();
        $this->actingAs($me)->post($this->url('finish', $report->id))->assertForbidden();
        $this->actingAs($me)->post(route('admin.field-service.service-reports.media.store', $report->id), [
            'collection' => 'after', 'files' => [UploadedFile::fake()->image('a.jpg')],
        ])->assertForbidden();
        $this->assertSame('Kabel diganti.', $report->fresh()->action_taken);

        $this->actingAs($me)->get($this->url('show', $report->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('report.status', 'done')->where('report.can.edit', false)->where('report.urls.pdf_download', fn (string $u) => str_contains($u, 'download=1')));
    }
}
