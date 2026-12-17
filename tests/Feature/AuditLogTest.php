<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Notifications\ReportAssigned;
use App\Domain\Site\Models\Inquiry;
use App\Domain\Site\Notifications\NewInquiry;
use App\Domain\System\SystemServiceProvider;
use App\Models\User;
use App\Support\Access;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru
        $this->app->register(SystemServiceProvider::class);
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    public function test_a_change_records_who_changed_what_from_which_value(): void
    {
        $actor = User::factory()->withRole(Access::ADMIN_SISTEM)->create(['is_active' => true]);
        $target = User::factory()->create(['name' => 'Nama Lama']);
        $this->actingAs($actor);

        $target->update(['name' => 'Nama Baru', 'password' => 'rahasia-banget-1']);

        $log = Activity::where('subject_type', 'user')->where('subject_id', $target->id)->where('event', 'updated')->latest('id')->firstOrFail();
        $this->assertSame($actor->id, $log->causer_id);
        $this->assertSame('Nama Baru', $log->properties['attributes']['name']);
        $this->assertSame('Nama Lama', $log->properties['old']['name']);
        $this->assertArrayNotHasKey('password', $log->properties['attributes']);
        $this->assertStringNotContainsString('rahasia', Activity::all()->toJson(), 'kata sandi tidak boleh masuk log');
    }

    public function test_giving_and_taking_roles_and_permissions_is_recorded(): void
    {
        $director = User::factory()->withRole(Access::DIREKTUR)->create();
        $user = User::factory()->create();
        $this->actingAs($director);

        $user->assignRole(Access::KEUANGAN);
        Role::findByName(Access::KEUANGAN)->givePermissionTo('voucher.periksa');
        $user->removeRole(Access::KEUANGAN);

        $logs = Activity::where('log_name', 'akses')->latest('id')->get();
        $this->assertSame(['Peran dicabut: Keuangan', 'Hak akses diberikan: voucher.periksa', 'Peran diberikan: Keuangan'], $logs->take(3)->pluck('description')->all());
        $this->assertSame($director->id, $logs->first()->causer_id);
        $this->assertSame($user->id, $logs->first()->subject_id);
    }

    public function test_the_sync_command_stays_quiet_when_nothing_changed(): void
    {
        Access::sync();
        $before = Activity::count();

        Access::sync();

        $this->assertSame($before, Activity::count());
    }

    public function test_sign_ins_and_failed_attempts_are_recorded(): void
    {
        $user = User::factory()->create();

        event(new Login('web', $user, false));
        event(new Failed('web', null, ['email' => 'salah@example.test', 'password' => 'x']));

        $this->assertSame($user->id, Activity::where('event', 'login')->firstOrFail()->causer_id);
        $failed = Activity::where('event', 'login_failed')->firstOrFail();
        $this->assertSame('salah@example.test', $failed->properties['email']);
        $this->assertStringNotContainsString('"x"', $failed->properties->toJson());
    }

    public function test_only_audit_viewers_open_the_log_and_nobody_can_edit_or_delete_it(): void
    {
        $this->actingAs(User::factory()->withRole(Access::ADMIN_SISTEM)->create(['is_active' => true]));
        $this->get('/admin/activity-log')->assertForbidden();

        $this->actingAs(User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]));
        $report = ServiceReport::factory()->create();
        $report->update(['customer_name' => 'RS Contoh']);

        $log = Activity::where('subject_type', 'service_report')->latest('id')->firstOrFail();
        $this->get('/admin/activity-log')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/system/activity-log/index')
            ->where('table.data', fn ($rows) => collect($rows)->contains(fn ($r) => $r['id'] === $log->id && collect($r['changes'])->contains(fn ($c) => str_contains($c, 'RS Contoh')))));

        // Tidak ada rute ubah atau hapus.
        foreach (['post', 'put', 'patch', 'delete'] as $method) {
            $this->{$method}('/admin/activity-log')->assertStatus(405);
            $this->{$method}("/admin/activity-log/{$log->id}")->assertStatus(404);
        }
        $this->assertNotNull($log->fresh());
    }

    public function test_a_deleted_inquiry_stays_readable_in_the_log_in_indonesian(): void
    {
        $this->actingAs(User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]));
        $inquiry = Inquiry::create(['name' => 'Budi', 'email' => 'budi@example.test', 'phone' => '0811000111', 'topic' => 'service', 'message' => 'Monitor mati', 'status' => 'new', 'ip' => '203.0.113.9']);
        $inquiry->update(['status' => 'done']);
        $inquiry->delete();

        $deleted = Activity::where('subject_type', 'inquiry')->where('event', 'deleted')->sole();
        // Data pribadi pengunjung tidak ikut tersimpan di log, baik saat dibuat, diubah, maupun dihapus.
        $this->assertSame('service', $deleted->properties['old']['topic']);
        $stored = Activity::where('subject_type', 'inquiry')->get()->toJson();
        foreach (['Monitor mati', '203.0.113.9', 'budi@example.test', '0811000111'] as $secret) {
            $this->assertStringNotContainsString($secret, $stored);
        }

        $this->get('/admin/activity-log')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('table.data', fn ($rows) => collect($rows)->contains(fn ($r) => $r['id'] === $deleted->id
                && $r['description'] === 'Dihapus' && $r['subject_name'] === 'Budi' && in_array('Keperluan: service', $r['changes'], true) && ! str_contains(json_encode($r['changes']), 'Monitor'))
                && collect($rows)->contains(fn ($r) => $r['event'] === 'updated' && in_array('Status: new → done', $r['changes'], true)))
            ->where('filterOptions.event.password_reset', 'Sandi diatur ulang'));
    }

    public function test_mail_notifications_are_queued_not_sent_inside_the_request(): void
    {
        $this->assertInstanceOf(ShouldQueue::class, new ReportAssigned(ServiceReport::factory()->make()));
        $this->assertTrue(is_subclass_of(NewInquiry::class, ShouldQueue::class));

        // Surel penugasan memuat tautan ke layar laporan servis (domain FieldService).
        $this->app->register(FieldServiceServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Queue::fake();
        $tech = User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]);
        ServiceReport::factory()->create()->assignTo($tech);

        Queue::assertPushed(SendQueuedNotifications::class);
    }
}
