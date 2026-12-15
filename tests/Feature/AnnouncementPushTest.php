<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Announcement;
use App\Domain\Hr\Models\Employee;
use App\Jobs\SendWebPush;
use App\Models\PushSubscription;
use App\Models\User;
use App\Support\Access;
use App\Support\Bell;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

/** Pengumuman perusahaan (tulis di back office, baca di ponsel) dan notifikasi push ke perangkat yang berlangganan. */
class AnnouncementPushTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(HrServiceProvider::class);
        $this->withoutVite();
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    private function user(string $role): User
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);
        Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name]);

        return $user;
    }

    /** @return array<string, mixed> */
    private function subscription(string $endpoint = 'https://push.example.com/abc'): array
    {
        return ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'BPkey', 'auth' => 'authkey']];
    }

    public function test_hr_publishes_and_everyone_is_told_except_the_author(): void
    {
        $hr = $this->user(Access::SDM);
        $a = $this->user(Access::KARYAWAN);
        $b = $this->user(Access::TEKNISI);

        $this->actingAs($hr)->post(route('admin.hr.announcements.store'), ['title' => 'Libur Natal', 'body' => "Kantor libur 25 Des.\nMasuk lagi 28 Des.", 'pinned' => true, 'notify' => true])->assertSessionHasNoErrors();

        $this->assertSame(1, Announcement::count());
        $this->assertCount(1, $a->notifications);
        $this->assertCount(1, $b->notifications);
        $this->assertCount(0, $hr->notifications);

        $this->post(route('admin.hr.announcements.store'), ['title' => 'Diam-diam', 'body' => 'tanpa notifikasi', 'notify' => false])->assertSessionHasNoErrors();
        $this->assertCount(1, $a->fresh()->notifications);
    }

    public function test_only_announcement_managers_write_and_everyone_reads_active_ones(): void
    {
        $emp = $this->user(Access::KARYAWAN);
        $this->actingAs($emp)->post(route('admin.hr.announcements.store'), ['title' => 'x', 'body' => 'y'])->assertForbidden();
        $this->get(route('admin.hr.announcements.index'))->assertForbidden();

        Announcement::create(['title' => 'Lama', 'body' => 'sudah lewat', 'expires_on' => '2026-12-14']);
        Announcement::create(['title' => 'Biasa', 'body' => 'isi']);
        Announcement::create(['title' => 'Penting', 'body' => 'isi', 'pinned' => true, 'expires_on' => '2026-12-15']);

        $this->get(route('admin.mobile.pengumuman'))->assertOk()->assertInertia(fn ($p) => $p->where('items.0.title', 'Penting')->where('items.1.title', 'Biasa')->has('items', 2));
        $this->get(route('admin.mobile.home'))->assertOk()->assertInertia(fn ($p) => $p->has('announcements', 2));
    }

    public function test_a_device_subscribes_once_and_can_unsubscribe(): void
    {
        $me = $this->user(Access::KARYAWAN);
        $this->actingAs($me);

        $this->postJson(route('admin.mobile.push.store'), $this->subscription())->assertNoContent();
        $this->postJson(route('admin.mobile.push.store'), $this->subscription())->assertNoContent();
        $this->assertSame(1, PushSubscription::count());
        $this->postJson(route('admin.mobile.push.store'), ['endpoint' => 'http://insecure.example.com/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']])->assertUnprocessable();

        $this->deleteJson(route('admin.mobile.push.destroy'), ['endpoint' => 'https://push.example.com/abc'])->assertNoContent();
        $this->assertSame(0, PushSubscription::count());
    }

    public function test_a_push_is_queued_only_for_people_with_a_subscribed_device(): void
    {
        Queue::fake();
        $with = $this->user(Access::KARYAWAN);
        $without = $this->user(Access::KARYAWAN);
        PushSubscription::create(['user_id' => $with->id, 'endpoint_hash' => hash('sha256', 'https://push.example.com/abc'), 'endpoint' => 'https://push.example.com/abc', 'public_key' => 'k', 'auth_token' => 'a']);

        Bell::send($with, 'Judul', 'Isi', null);
        Bell::send($without, 'Judul', 'Isi', null);

        Queue::assertPushed(SendWebPush::class, 1);
        Queue::assertPushed(SendWebPush::class, fn (SendWebPush $j) => $j->userId === $with->id && $j->title === 'Judul');
        $this->assertCount(1, $without->notifications, 'lonceng tetap bekerja tanpa push');
    }
}
