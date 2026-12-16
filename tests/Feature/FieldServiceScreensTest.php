<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\Partner;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Notifications\ReportAssigned;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar admin domain Servis lapangan: laporan servis, mitra rumah sakit (peta), dan brand & klien. */
class FieldServiceScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru
        Storage::fake('local');
        Storage::fake('public');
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

    private function url(string $name, mixed ...$params): string
    {
        return route("admin.field-service.{$name}", $params);
    }

    /** @return list<int> */
    private function ids(TestResponse $response): array
    {
        return array_map('intval', array_column($response->viewData('page')['props']['table']['data'], 'id'));
    }

    // --- Akses per peran ------------------------------------------------------------------------------------------

    public function test_each_role_reaches_only_its_own_areas(): void
    {
        $screens = [
            'service-reports.index' => ['admin' => 200, 'service_admin' => 200, 'technician' => 200, 'editor' => 403],
            'service-reports.create' => ['admin' => 200, 'service_admin' => 200, 'technician' => 403, 'editor' => 403],
            'partner-locations.index' => ['admin' => 200, 'service_admin' => 200, 'technician' => 403, 'editor' => 403],
            'partner-locations.create' => ['admin' => 200, 'service_admin' => 200, 'technician' => 403, 'editor' => 403],
            'partners.index' => ['admin' => 200, 'service_admin' => 200, 'technician' => 403, 'editor' => 200],
            'partners.create' => ['admin' => 200, 'service_admin' => 200, 'technician' => 403, 'editor' => 200],
        ];

        foreach ($screens as $route => $expected) {
            foreach ($expected as $role => $status) {
                $this->actingAs($this->user($role))->get($this->url($route))->assertStatus($status);
            }
        }

        auth()->logout();
        $this->get($this->url('service-reports.index'))->assertRedirect('/admin/login');
    }

    public function test_navigation_is_limited_to_what_each_role_can_open(): void
    {
        $nav = function (User $u): array {
            $labels = [];
            foreach ($this->actingAs($u)->get('/admin')->viewData('page')['props']['admin']['nav'] as $group) {
                array_push($labels, ...array_column($group['items'], 'label'));
            }

            return $labels;
        };

        $this->assertContains('Laporan Servis', $nav($this->user('service_admin')));
        $this->assertContains('Mitra Rumah Sakit (Peta)', $nav($this->user('service_admin')));
        $this->assertNotContains('Mitra Rumah Sakit (Peta)', $nav($this->user('editor')));
        $this->assertContains('Merek (Brand)', $nav($this->user('editor')));
    }

    // --- Daftar dan pembatasan baris -----------------------------------------------------------------------------------

    public function test_technician_only_sees_and_opens_assigned_reports(): void
    {
        $tech = $this->user('technician');
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create(['technician_id' => $this->user('technician')->id]);
        $unassigned = ServiceReport::factory()->create();

        $this->actingAs($tech);
        $this->assertSame([$mine->id], $this->ids($this->get($this->url('service-reports.index'))));

        foreach ([$other, $unassigned] as $hidden) {
            $this->get($this->url('service-reports.show', $hidden->id))->assertNotFound();
            $this->get($this->url('service-reports.edit', $hidden->id))->assertNotFound();
            $this->put($this->url('service-reports.update', $hidden->id), ['action_taken' => 'x'])->assertNotFound();
            $this->post($this->url('service-reports.progress', $hidden->id), ['status' => 'done', 'job_summary' => 'x', 'action_taken' => 'x'])->assertNotFound();
        }
        $this->get($this->url('service-reports.edit', $mine->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/field-service/service-reports/form')->where('mode', 'edit'));
        $this->assertSame('open', $unassigned->fresh()->status);

        $this->actingAs($this->user('service_admin'));
        $this->assertCount(3, $this->ids($this->get($this->url('service-reports.index'))));
    }

    public function test_scope_visible_to_gives_managers_everything_technicians_their_own_and_others_nothing(): void
    {
        $tech = $this->user('technician');
        ServiceReport::factory()->create(['technician_id' => $tech->id]);
        ServiceReport::factory()->count(2)->create();

        $this->assertSame(3, ServiceReport::visibleTo($this->user('service_admin'))->count());
        $this->assertSame(1, ServiceReport::visibleTo($tech)->count());
        $this->assertSame(0, ServiceReport::visibleTo($this->user('editor'))->count());
    }

    public function test_the_list_searches_filters_by_status_technician_and_date(): void
    {
        $tech = $this->user('technician');
        $old = ServiceReport::factory()->create(['opened_at' => '2026-01-10 09:00:00', 'customer_name' => 'RS Alfa']);
        $mid = ServiceReport::factory()->create(['opened_at' => '2026-02-15 09:00:00', 'customer_name' => 'RS Beta', 'technician_id' => $tech->id, 'status' => 'progress']);
        $new = ServiceReport::factory()->create(['opened_at' => '2026-03-20 09:00:00', 'customer_name' => 'RS Gamma']);
        $this->actingAs($this->user('service_admin'));
        $index = $this->url('service-reports.index');

        $this->assertSame([$mid->id], $this->ids($this->get($index.'?'.http_build_query(['filters' => ['opened_from' => '2026-02-01', 'opened_to' => '2026-02-28']]))));
        $this->assertEqualsCanonicalizing([$mid->id, $new->id], $this->ids($this->get($index.'?'.http_build_query(['filters' => ['opened_from' => '2026-02-01']]))));
        $this->assertSame([$mid->id], $this->ids($this->get($index.'?'.http_build_query(['filters' => ['status' => 'progress']]))));
        $this->assertSame([$mid->id], $this->ids($this->get($index.'?'.http_build_query(['filters' => ['technician_id' => $tech->id]]))));
        $this->assertSame([$old->id], $this->ids($this->get($index.'?search=Alfa')));
        $this->assertSame([$new->id, $mid->id, $old->id], $this->ids($this->get($index)), 'terbaru dulu');
    }

    // --- Membuat dan menugaskan -----------------------------------------------------------------------------------------

    public function test_a_report_is_created_and_a_technician_can_be_assigned_at_the_same_time(): void
    {
        Notification::fake();
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $this->actingAs($admin);

        $response = $this->post($this->url('service-reports.store'), [
            'opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS Baru', 'device_name' => 'USG', 'complaint' => 'Gambar bergaris',
            'details' => ['fse_name' => 'Tirta', 'job_info' => ['repair'], 'email' => 'cs@rs.test'], 'assign_to' => $tech->id,
        ]);

        $report = ServiceReport::firstOrFail();
        $response->assertRedirect($this->url('service-reports.edit', $report->id))->assertSessionHas('success');
        $this->assertSame([$tech->id, 'progress', $admin->id], [$report->technician_id, $report->status, $report->created_by]);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        $this->assertSame(['Tirta', ['repair']], [$report->details['fse_name'], $report->details['job_info']]);
        Notification::assertSentTo($tech, ReportAssigned::class);
    }

    public function test_creating_without_a_technician_works_and_an_editor_cannot_be_picked(): void
    {
        $this->actingAs($this->user('service_admin'));
        $editor = $this->user('editor');
        $base = ['opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS Lain', 'device_name' => 'ECG', 'complaint' => 'Mati'];

        $this->post($this->url('service-reports.store'), $base)->assertSessionHasNoErrors();
        $this->assertNull(ServiceReport::firstOrFail()->technician_id);
        $this->assertSame('open', ServiceReport::firstOrFail()->status);

        $this->post($this->url('service-reports.store'), [...$base, 'assign_to' => $editor->id])->assertSessionHasErrors('assign_to');
        $this->post($this->url('service-reports.store'), [...$base, 'customer_name' => ''])->assertSessionHasErrors('customer_name');
        $this->assertSame(1, ServiceReport::count());
    }

    public function test_technicians_cannot_create_report_and_only_admins_with_the_permission_can_delete(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id]);

        $this->actingAs($tech)->post($this->url('service-reports.store'), ['customer_name' => 'x'])->assertForbidden();
        $this->actingAs($tech)->delete($this->url('service-reports.destroy', $report->id))->assertForbidden();
        $this->actingAs($this->user('service_admin'))->delete($this->url('service-reports.destroy', $report->id))->assertForbidden();
        $this->assertModelExists($report);

        $this->actingAs($this->user('admin'))->delete($this->url('service-reports.destroy', $report->id))->assertRedirect($this->url('service-reports.index'));
        $this->assertModelMissing($report);
    }

    public function test_done_report_cannot_be_deleted_until_reopened(): void
    {
        $report = ServiceReport::factory()->create(['status' => 'done', 'completed_at' => now()]);
        $admin = $this->user('admin');

        $this->actingAs($admin)->get($this->url('service-reports.show', $report->id))->assertInertia(fn (Assert $p) => $p->where('report.can.delete', false));
        $this->delete($this->url('service-reports.destroy', $report->id))->assertSessionHas('error');
        $this->assertModelExists($report);

        $report->reopen($admin, 'Salah input');
        $this->delete($this->url('service-reports.destroy', $report->id))->assertRedirect($this->url('service-reports.index'));
        $this->assertModelMissing($report);
    }

    public function test_assigning_moves_open_report_to_progress_logs_it_and_emails_the_technician(): void
    {
        Notification::fake();
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create();

        $this->actingAs($admin)->post($this->url('service-reports.assign', $report->id), ['technician_id' => $tech->id])->assertSessionHas('success');

        $report->refresh();
        $this->assertSame([$tech->id, 'progress'], [$report->technician_id, $report->status]);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        Notification::assertSentTo($tech, ReportAssigned::class);
    }

    public function test_only_active_technicians_can_be_assigned_and_technicians_cannot_assign(): void
    {
        $report = ServiceReport::factory()->create();
        $tech = $this->user('technician');

        $this->actingAs($this->user('service_admin'))->post($this->url('service-reports.assign', $report->id), ['technician_id' => $this->user('editor')->id])
            ->assertSessionHasErrors('technician_id');
        $this->assertNull($report->fresh()->technician_id);

        $this->actingAs($tech)->post($this->url('service-reports.assign', $report->id), ['technician_id' => $tech->id])->assertForbidden();
    }

    // --- Mengerjakan, selesai, buka kembali -----------------------------------------------------------------------------

    public function test_technician_can_finish_own_report_and_completion_is_logged(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'progress']);
        $finish = ['status' => 'done', 'job_summary' => 'Ganti PSU', 'action_taken' => 'PSU diganti, alat normal.'];

        // Sama dengan aplikasi mobile: belum ada tanda tangan pelanggan, belum boleh Selesai.
        $this->actingAs($tech)->post($this->url('service-reports.progress', $report->id), $finish)->assertSessionHas('error');
        $this->assertSame('progress', $report->fresh()->status);
        $report->update(['details' => ['approved_by' => 'Ns. Dewi', 'approved_signature' => 'data:image/png;base64,AAAA']]);

        $this->post($this->url('service-reports.progress', $report->id), [...$finish, 'job_summary' => ''])
            ->assertSessionHasErrors('job_summary');

        $this->post($this->url('service-reports.progress', $report->id), $finish)->assertSessionHas('success');

        $report->refresh();
        $this->assertSame('done', $report->status);
        $this->assertNotNull($report->completed_at);
        $this->assertSame('PSU diganti, alat normal.', $report->action_taken);
        $this->assertStringContainsString('Ganti PSU', $report->logs()->first()->note);
    }

    public function test_done_report_is_locked_for_everyone_but_can_still_be_viewed_and_printed(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'done', 'completed_at' => now()]);

        foreach ([$tech, $this->user('service_admin'), $this->user('admin')] as $user) {
            $this->actingAs($user);
            $this->get($this->url('service-reports.edit', $report->id))->assertForbidden();
            $this->put($this->url('service-reports.update', $report->id), ['action_taken' => 'ubah'])->assertForbidden();
            $this->post($this->url('service-reports.progress', $report->id), ['status' => 'progress', 'job_summary' => 'x', 'action_taken' => 'x'])->assertForbidden();
            $this->post($this->url('service-reports.assign', $report->id), ['technician_id' => $tech->id])->assertForbidden();
            $this->get($this->url('service-reports.show', $report->id))->assertOk()->assertInertia(fn (Assert $p) => $p
                ->component('admin/field-service/service-reports/show')->where('report.can.edit', false)->where('report.urls.pdf', route('service-reports.pdf', $report->id)));
        }
        $this->assertNull($report->fresh()->action_taken);
    }

    public function test_only_admins_can_reopen_a_done_report_and_it_needs_a_reason(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'done', 'completed_at' => now()]);
        $reopen = $this->url('service-reports.reopen', $report->id);

        $this->actingAs($tech)->post($reopen, ['note' => 'Saya mau'])->assertForbidden();

        $admin = $this->user('service_admin');
        $this->actingAs($admin)->post($reopen, ['note' => ''])->assertSessionHasErrors('note');
        $this->assertSame('done', $report->fresh()->status);

        $this->post($reopen, ['note' => 'Foto sesudah belum lengkap'])->assertSessionHas('success');

        $report->refresh();
        $this->assertSame('progress', $report->status);
        $this->assertNull($report->completed_at);
        $this->assertSame('Dibuka kembali: Foto sesudah belum lengkap', $report->logs()->first()->note);
        $this->assertSame($admin->id, $report->logs()->first()->user_id);
        $this->actingAs($tech)->get($this->url('service-reports.edit', $report->id))->assertOk();
    }

    public function test_reopening_a_report_that_is_not_done_becomes_an_error_message_not_a_crash(): void
    {
        $open = ServiceReport::factory()->create();

        $this->actingAs($this->user('service_admin'))->from('/admin')->post($this->url('service-reports.reopen', $open->id), ['note' => 'x'])
            ->assertRedirect('/admin')->assertSessionHas('error', 'Laporan tidak bisa dibuka kembali.');
        $this->assertSame('open', $open->fresh()->status);
    }

    // --- Mengisi laporan ----------------------------------------------------------------------------------------------

    public function test_technician_saving_the_form_keeps_request_details_and_cannot_change_them(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create([
            'technician_id' => $tech->id,
            'details' => ['customer_person' => 'dr. Budi', 'job_info' => ['repair'], 'fse_name' => 'Tirta', 'notif_open' => '2026-12-01'],
        ]);

        $this->actingAs($tech)->put($this->url('service-reports.update', $report->id), [
            'customer_name' => 'DIUBAH TEKNISI', 'complaint' => 'DIUBAH',
            'action_taken' => 'Ganti kabel',
            'details' => ['conclusion' => 'Alat berfungsi normal', 'fse_name' => 'Diubah Teknisi', 'notif_open' => '2020-01-01', 'customer_person' => 'Orang Lain', 'job_info' => ['training']],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $report->refresh();
        $this->assertSame('Alat berfungsi normal', $report->details['conclusion']);
        $this->assertSame('Ganti kabel', $report->action_taken);
        $this->assertSame(['dr. Budi', ['repair'], 'Tirta', '2026-12-01'], [$report->details['customer_person'], $report->details['job_info'], $report->details['fse_name'], $report->details['notif_open']]);
        $this->assertNotSame('DIUBAH TEKNISI', $report->customer_name);
    }

    public function test_an_admin_edits_the_request_and_the_work_result_and_rows_can_be_emptied(): void
    {
        $report = ServiceReport::factory()->create(['details' => ['device_rows' => [['description' => 'Lama']], 'conclusion' => 'Lama']]);
        $this->actingAs($this->user('service_admin'));

        $this->put($this->url('service-reports.update', $report->id), [
            'opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS Diubah', 'device_name' => 'ECG', 'complaint' => 'Baru',
            'details' => [
                'fse_name' => 'Rendi', 'device_rows' => [], 'job_info' => ['ppm', 'repair'],
                'spareparts' => [['qty' => '2', 'part_no' => 'P-1', 'description' => 'Kabel', 'status' => 'Implemented']],
                'travel_start' => '2026-12-04 07:00:00', 'device_rows_junk' => 'x',
            ],
        ])->assertSessionHasNoErrors();

        $report->refresh();
        $this->assertSame('RS Diubah', $report->customer_name);
        $this->assertSame([], $report->details['device_rows']);
        $this->assertSame('Lama', $report->details['conclusion'], 'kunci yang tidak dikirim tidak hilang');
        $this->assertSame('Kabel', $report->details['spareparts'][0]['description']);
        $this->assertArrayNotHasKey('device_rows_junk', $report->details);
    }

    public function test_the_form_rejects_bad_sparepart_rows_and_unknown_job_types(): void
    {
        $report = ServiceReport::factory()->create();

        $this->actingAs($this->user('service_admin'))->put($this->url('service-reports.update', $report->id), [
            'opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS', 'device_name' => 'ECG', 'complaint' => 'x',
            'details' => ['spareparts' => [['description' => '']], 'job_info' => ['hack']],
        ])->assertSessionHasErrors(['details.spareparts.0.description', 'details.job_info.0']);
    }

    public function test_only_png_signatures_are_accepted(): void
    {
        $report = ServiceReport::factory()->create();
        $this->actingAs($this->user('service_admin'));
        $put = fn (string $sig) => $this->put($this->url('service-reports.update', $report->id), [
            'opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS', 'device_name' => 'ECG', 'complaint' => 'x', 'details' => ['carried_signature' => $sig],
        ]);

        $put('javascript:alert(1)')->assertSessionHasErrors('details.carried_signature');
        $put('data:image/png;base64,iVBORw0KGgo=')->assertSessionHasNoErrors();
        $this->assertSame('data:image/png;base64,iVBORw0KGgo=', $report->fresh()->details['carried_signature']);
    }

    // --- Foto dan lampiran -------------------------------------------------------------------------------------------

    public function test_photos_and_attachments_are_uploaded_to_the_private_disk_and_can_be_removed(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $this->actingAs($tech);
        $media = $this->url('service-reports.media.store', $report->id);

        $this->post($media, ['collection' => 'before', 'files' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.png')]])->assertSessionHasNoErrors();
        $this->post($media, ['collection' => 'attachments', 'files' => [UploadedFile::fake()->create('lap.pdf', 100, 'application/pdf')]])->assertSessionHasNoErrors();

        $this->assertCount(2, $report->getMedia('before'));
        $this->assertCount(1, $report->getMedia('attachments'));
        $this->assertSame('local', $report->getFirstMedia('before')->disk);
        Storage::disk('local')->assertExists($report->getFirstMedia('before')->getPathRelativeToRoot());

        $this->get($this->url('service-reports.edit', $report->id))->assertInertia(fn (Assert $p) => $p->has('report.media.before', 2)->has('report.media.attachments', 1));

        $first = $report->getFirstMedia('before');
        $this->delete($this->url('service-reports.media.destroy', $report->id, $first->id))->assertSessionHas('success');
        $this->assertCount(1, $report->fresh()->getMedia('before'));
    }

    public function test_upload_validates_type_size_and_the_photo_limit_and_respects_ownership(): void
    {
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create();
        $this->actingAs($tech);

        $this->post($this->url('service-reports.media.store', $report->id), ['collection' => 'before', 'files' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('files.0');
        $this->post($this->url('service-reports.media.store', $report->id), ['collection' => 'before', 'files' => [UploadedFile::fake()->image('big.jpg')->size(9000)]])->assertSessionHasErrors('files.0');
        $this->post($this->url('service-reports.media.store', $report->id), ['collection' => 'secret', 'files' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('collection');
        $this->post($this->url('service-reports.media.store', $report->id), ['collection' => 'problem', 'files' => array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 5))])->assertSessionHasErrors('files');
        $this->assertSame(0, $report->media()->count());

        $this->post($this->url('service-reports.media.store', $other->id), ['collection' => 'before', 'files' => [UploadedFile::fake()->image('a.jpg')]])->assertNotFound();

        $report->update(['status' => 'done']);
        $this->post($this->url('service-reports.media.store', $report->id), ['collection' => 'before', 'files' => [UploadedFile::fake()->image('a.jpg')]])->assertForbidden();
    }

    // --- Berbagi, notifikasi, dasbor -------------------------------------------------------------------------------------

    public function test_share_links_only_exist_when_the_customer_contact_exists_and_the_qr_is_served(): void
    {
        $this->actingAs($this->user('service_admin'));
        $with = ServiceReport::factory()->create(['status' => 'done', 'customer_phone' => '08123456789', 'details' => ['email' => 'cs@rs.test']]);
        $without = ServiceReport::factory()->create(['status' => 'done', 'customer_phone' => null]);

        $this->get($this->url('service-reports.show', $with->id))->assertInertia(fn (Assert $p) => $p
            ->where('report.share.survey_whatsapp', fn ($v) => str_starts_with($v, 'https://wa.me/628123456789?text='))
            ->where('report.share.report_email', fn ($v) => str_starts_with($v, 'mailto:cs@rs.test')));
        $this->get($this->url('service-reports.show', $without->id))->assertInertia(fn (Assert $p) => $p
            ->where('report.share.survey_whatsapp', null)->where('report.share.report_email', null)->where('report.share.survey_url', fn ($v) => str_contains($v, 'docs.google.com/forms')));

        $this->get($this->url('service-reports.survey-qr'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_assignment_notifications_point_to_the_new_report_screen(): void
    {
        $admin = $this->user('service_admin');
        $tech = $this->user('technician');
        $report = ServiceReport::factory()->create();

        $report->assignTo($tech, $admin);

        $url = route('admin.field-service.service-reports.show', $report->id);
        $this->assertSame($url, $tech->notifications()->first()->data['actions'][0]['url']);
    }

    public function test_technician_lands_on_reports_while_others_keep_the_dashboard(): void
    {
        $this->actingAs($this->user('technician'))->get('/admin')->assertRedirect($this->url('service-reports.index'));
        $this->actingAs($this->user('service_admin'))->get('/admin')->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/dashboard'));
    }

    public function test_dashboard_shows_service_counts_and_latest_reports_to_service_admins_only(): void
    {
        ServiceReport::factory()->count(2)->create();
        ServiceReport::factory()->create(['status' => 'progress']);
        ServiceReport::factory()->create(['status' => 'done', 'completed_at' => now()]);
        PartnerLocation::create(['province_code' => '35', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. A', 'maintenance_count' => 3]);

        $sections = function (User $u): array {
            $page = $this->actingAs($u)->get('/admin')->viewData('page');

            return array_column($page['props']['sections'] ?? [], null, 'title');
        };

        $servis = $sections($this->user('service_admin'))['Servis']['cards'];
        $this->assertSame([2, 1, 1, 1], array_column($servis, 'value'));
        $this->assertSame('1 selesai minggu ini', $servis[2]['description']);
        $this->assertSame('1 provinsi · 3 maintenance', $servis[3]['description']);
        $this->assertCount(4, $sections($this->user('service_admin'))['Laporan terbaru']['cards']);

        foreach (['editor', 'finance_checker'] as $role) {
            $this->assertArrayNotHasKey('Servis', $sections($this->user($role)));
        }
    }

    // --- Mitra rumah sakit dan peta ---------------------------------------------------------------------------------

    public function test_adding_a_hospital_fills_the_province_name_from_the_code_and_rejects_duplicates(): void
    {
        $this->actingAs($this->user('service_admin'));
        $data = ['province_code' => '35', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. Mayjen Prof. Dr. Moestopo 6-8', 'maintenance_count' => 4];

        $this->post($this->url('partner-locations.store'), $data)->assertSessionHasNoErrors()->assertRedirect($this->url('partner-locations.index'));
        $this->assertSame('Jawa Timur', PartnerLocation::firstOrFail()->province_name);

        $this->post($this->url('partner-locations.store'), [...$data, 'address' => 'x'])->assertSessionHasErrors('hospital_name');
        $this->post($this->url('partner-locations.store'), [...$data, 'province_code' => '99'])->assertSessionHasErrors('province_code');
        $this->post($this->url('partner-locations.store'), [...$data, 'province_code' => '31'])->assertSessionHasNoErrors();
        $this->assertSame(2, PartnerLocation::count());
    }

    public function test_a_hospital_can_be_edited_keeping_its_own_name_and_deleted(): void
    {
        $this->actingAs($this->user('service_admin'));
        $location = PartnerLocation::create(['province_code' => '35', 'province_name' => '', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. A', 'maintenance_count' => 1]);

        $this->put($this->url('partner-locations.update', $location->id), ['province_code' => '35', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. B', 'maintenance_count' => 9])
            ->assertSessionHasNoErrors();
        $this->assertSame([9, 'Jl. B'], [$location->fresh()->maintenance_count, $location->fresh()->address]);

        $this->get($this->url('partner-locations.edit', $location->id))->assertInertia(fn (Assert $p) => $p->component('admin/field-service/partner-locations/form')->where('location.hospital_name', 'RS Soetomo'));
        $this->delete($this->url('partner-locations.destroy', $location->id))->assertRedirect($this->url('partner-locations.index'));
        $this->assertModelMissing($location);

        $this->actingAs($this->user('technician'))->post($this->url('partner-locations.store'), ['province_code' => '35'])->assertForbidden();
    }

    public function test_map_counts_hospitals_per_province_and_lists_provinces_without_a_shape(): void
    {
        foreach ([['18', 'RS A'], ['18', 'RS B'], ['35', 'RS C'], ['65', 'RS Utara']] as [$code, $name]) {
            PartnerLocation::create(['province_code' => $code, 'province_name' => '', 'hospital_name' => $name, 'address' => 'Jl. Uji', 'maintenance_count' => 2]);
        }

        $this->actingAs($this->user('service_admin'))->get($this->url('partner-locations.index'))->assertInertia(fn (Assert $p) => $p
            ->component('admin/field-service/partner-locations/index')
            ->where('map.totals', ['hospitals' => 4, 'provinces' => 3, 'maintenance' => 8])
            ->has('map.shapes', 32)
            ->where('map.shapes', fn ($shapes) => ! in_array('', array_column($shapes->toArray(), 'path'), true))
            ->where('map.provinces', fn ($rows) => array_column($rows->toArray(), 'count', 'code')['18'] === 2 && array_column($rows->toArray(), 'shape', 'code')['65'] === false)
            ->has('table.data', 4));
    }

    // --- Merek (brand) --------------------------------------------------------------------------------------------------

    public function test_brands_are_managed_by_content_editors_with_a_logo(): void
    {
        $this->actingAs($this->user('editor'));

        $this->post($this->url('partners.store'), ['name' => 'Mindray', 'url' => 'https://mindray.test', 'is_published' => true, 'logo' => UploadedFile::fake()->image('logo.png', 200, 100)])
            ->assertSessionHasNoErrors()->assertRedirect($this->url('partners.index'));
        $partner = Partner::firstOrFail();
        $this->assertSame(['brand', true], [$partner->type, $partner->is_published]);
        $this->assertCount(1, $partner->getMedia('images'));
        $this->assertSame(1, $partner->sort);

        $this->post($this->url('partners.update', $partner->id), ['_method' => 'put', 'name' => 'Mindray Medical', 'is_published' => false, 'remove_logo' => true])->assertSessionHasNoErrors();
        $partner->refresh();
        $this->assertSame(['brand', 'Mindray Medical', false, 0], [$partner->type, $partner->name, $partner->is_published, $partner->getMedia('images')->count()]);

        $this->post($this->url('partners.store'), ['name' => '', 'url' => 'bukan-url'])->assertSessionHasErrors(['name', 'url']);
        $this->post($this->url('partners.store'), ['name' => 'X', 'logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')])->assertSessionHasErrors('logo');
    }

    public function test_brand_list_toggles_visibility_and_deletes(): void
    {
        $brand = Partner::create(['type' => 'brand', 'name' => 'Mindray', 'sort' => 1, 'is_published' => true]);
        $other = Partner::create(['type' => 'brand', 'name' => 'Philips', 'sort' => 2, 'is_published' => true]);
        $this->actingAs($this->user('editor'));

        $this->assertSame([$brand->id, $other->id], $this->ids($this->get($this->url('partners.index'))));

        $this->post($this->url('partners.toggle', $brand->id))->assertSessionHas('success');
        $this->assertFalse($brand->fresh()->is_published);
        $this->assertSame(['Philips'], Partner::visible()->pluck('name')->all());

        $this->delete($this->url('partners.destroy', $other->id))->assertRedirect($this->url('partners.index'));
        $this->assertModelMissing($other);

        $this->actingAs($this->user('technician'))->post($this->url('partners.toggle', $brand->id))->assertForbidden();
    }
}
