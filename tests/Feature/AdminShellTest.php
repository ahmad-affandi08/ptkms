<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Admin\Table;
use App\Models\User;
use App\Support\Access;
use App\Support\Bell;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AdminShellTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    private function user(string $role = Access::DIREKTUR, bool $active = true): User
    {
        return User::factory()->withRole($role)->create(['is_active' => $active, 'password' => 'secret-pass-1']);
    }

    public function test_guests_are_sent_to_the_login_screen_and_can_sign_in(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/auth/login')->has('urls.login'));

        $user = $this->user();
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $this->post('/admin/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($user);
        $this->get('/admin/login')->assertRedirect('/admin');

        $this->post('/admin/logout')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_an_inactive_account_cannot_sign_in_and_is_ejected_when_deactivated_mid_session(): void
    {
        $inactive = $this->user(active: false);
        $this->post('/admin/login', ['email' => $inactive->email, 'password' => 'secret-pass-1'])->assertSessionHasErrors('email');
        $this->assertGuest();

        $user = $this->user();
        $this->actingAs($user)->get('/admin')->assertOk();
        $user->update(['is_active' => false]);
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_repeated_wrong_passwords_are_throttled(): void
    {
        $user = $this->user();
        foreach (range(1, 5) as $i) {
            $this->post('/admin/login', ['email' => $user->email, 'password' => 'nope'])->assertSessionHasErrors('email');
        }
        $this->post('/admin/login', ['email' => $user->email, 'password' => 'secret-pass-1'])->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_the_dashboard_shares_the_user_permissions_and_a_navigation_limited_to_them(): void
    {
        $this->actingAs($this->user(Access::KARYAWAN))->get('/admin')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')->where('auth.can', [])->has('admin.urls.logout')->has('admin.nav')->has('flash'));

        $director = $this->user();
        $this->flushSession(); // AuthenticateSession: sesi yang sama tidak boleh berpindah ke akun lain
        $this->actingAs($director)->get('/admin')->assertInertia(fn (Assert $page) => $page->where('auth.user.id', $director->id)->where('auth.can', fn ($can) => in_array('akuntansi.lihat', collect($can)->all(), true)));
    }

    public function test_public_pages_do_not_receive_admin_props(): void
    {
        $this->actingAs($this->user())->get('/')->assertInertia(fn (Assert $page) => $page->missing('auth')->missing('admin'));
    }

    public function test_the_profile_can_be_changed_and_the_password_needs_the_current_one(): void
    {
        $user = $this->user();
        $this->actingAs($user)->get('/admin/profile')->assertInertia(fn (Assert $page) => $page->component('admin/profile')->where('profile.email', $user->email));

        $this->put('/admin/profile', ['name' => 'Nama Baru', 'email' => $user->email])->assertSessionHas('success');
        $this->assertSame('Nama Baru', $user->fresh()->name);

        $this->put('/admin/profile', ['name' => 'X', 'email' => $user->email, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass', 'current_password' => 'salah'])->assertSessionHasErrors('current_password');
        $plain = $this->user(Access::KARYAWAN);
        $this->flushSession();
        $this->actingAs($plain)->put('/admin/profile', ['name' => 'Ganti', 'email' => $plain->email])->assertSessionHasErrors(['name', 'email']);
        $this->put('/admin/profile', ['password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass', 'current_password' => 'secret-pass-1'])->assertSessionHas('success');
        $this->flushSession();
        $this->actingAs($user);
        $this->put('/admin/profile', ['name' => 'X', 'email' => $user->email, 'password' => 'brand-new-pass', 'password_confirmation' => 'brand-new-pass', 'current_password' => 'secret-pass-1'])->assertSessionHas('success');
        $this->assertTrue(Hash::check('brand-new-pass', $user->fresh()->password));

        $other = $this->user();
        $this->put('/admin/profile', ['name' => 'X', 'email' => $other->email])->assertSessionHasErrors('email');
    }

    public function test_password_reset_mail_points_to_the_admin_screen(): void
    {
        Notification::fake();
        $user = $this->user();

        $this->post('/admin/forgot-password', ['email' => $user->email])->assertSessionHas('success');
        Notification::assertSentTo($user, ResetPassword::class, function ($notification) use ($user) {
            $url = $notification->toMail($user)->actionUrl;
            $this->assertStringContainsString('/admin/reset-password/', $url);

            return true;
        });
        $this->post('/admin/forgot-password', ['email' => 'tidak@ada.test'])->assertSessionHas('success');
    }

    public function test_notifications_are_listed_and_marked_read_as_json(): void
    {
        $user = $this->user();
        Bell::send($user, 'Judul', 'Isi', 'https://x.test/a', 'Lihat');

        $this->actingAs($user)->getJson('/admin/notifications')->assertOk()->assertJsonPath('unread', 1)
            ->assertJsonPath('items.0.title', 'Judul')->assertJsonPath('items.0.url', 'https://x.test/a')->assertJsonPath('items.0.label', 'Lihat');
        $this->postJson('/admin/notifications/read')->assertOk()->assertJsonPath('unread', 0);
        $this->assertSame(0, $user->unreadNotifications()->count());
    }

    public function test_domain_exceptions_become_a_flash_message_and_missing_permissions_are_forbidden(): void
    {
        Route::middleware(['web', 'auth', 'admin'])->prefix('admin')->group(function () {
            Route::post('uji/gagal', fn () => throw new \DomainException('Stok tidak cukup.'))->name('admin.uji.gagal');
            Route::get('uji/izin', fn () => 'ok')->middleware('can_any:akuntansi.lihat,penjualan.kelola')->name('admin.uji.izin');
        });

        $this->flushSession();
        $this->actingAs($this->user(Access::KARYAWAN));
        $this->from('/admin')->post('/admin/uji/gagal')->assertRedirect('/admin')->assertSessionHas('error', 'Stok tidak cukup.');
        $this->get('/admin/uji/izin')->assertForbidden();
        $this->flushSession();
        $this->actingAs($this->user(Access::SALES))->get('/admin/uji/izin')->assertOk();
    }

    public function test_the_table_builder_searches_sorts_filters_and_paginates_from_the_query_string(): void
    {
        foreach (['Ani', 'Budi', 'Citra', 'Budiman', 'Dedi'] as $name) {
            User::factory()->create(['name' => $name, 'is_active' => $name !== 'Dedi']);
        }
        $table = fn (array $query) => Table::make(User::query()->whereIn('name', ['Ani', 'Budi', 'Citra', 'Budiman', 'Dedi']), Request::create('/x', 'GET', $query))
            ->search(['name', 'email'])->sortable(['name'])->defaultSort('id', 'desc')->filter('active', fn ($q, $v) => $q->where('is_active', (bool) $v))
            ->perPage(2)->map(fn (User $u) => ['name' => $u->name])->get();

        $this->assertSame([['name' => 'Budi'], ['name' => 'Budiman']], $table(['search' => 'budi', 'sort' => 'name', 'dir' => 'asc'])['data']);
        $this->assertSame(['Dedi', 'Budiman'], array_column($table([])['data'], 'name'), 'urutan bawaan: id menurun');
        $this->assertSame(['Dedi', 'Citra'], array_column($table(['sort' => 'name', 'dir' => 'desc'])['data'], 'name'));
        $this->assertSame(['Dedi', 'Budiman'], array_column($table(['sort' => 'password'])['data'], 'name'), 'kolom di luar daftar putih diabaikan');
        $this->assertSame(['Ani', 'Budi'], array_column($table(['sort' => 'name', 'dir' => 'asc'])['data'], 'name'));

        $page = $table(['page' => 2, 'filters' => ['active' => '1'], 'sort' => 'name', 'dir' => 'asc']);
        $this->assertSame(['Budiman', 'Citra'], array_column($page['data'], 'name'));
        $this->assertSame(['page' => 2, 'last_page' => 2, 'per_page' => 2, 'total' => 4], $page['meta']);
        $this->assertSame(['active' => '1'], $page['query']['filters']);
        $this->assertSame([], $table(['search' => '%'])['data'], 'karakter khusus LIKE tidak berlaku sebagai pola');
    }

    public function test_navigation_groups_follow_the_fixed_order_and_hide_what_the_user_cannot_use(): void
    {
        $user = $this->user(Access::KARYAWAN);
        $request = Request::create('/admin');
        $this->assertSame(['Pusat Bantuan'], collect(Registry::nav($user, $request))->flatMap(fn (array $g) => array_column($g['items'], 'label'))->all(), 'tanpa izin hanya Pusat Bantuan, yang terbuka untuk semua');
    }
}
