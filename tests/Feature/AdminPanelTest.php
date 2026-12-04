<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\System\SystemServiceProvider;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Gerbang panel admin baru dan layar domain Sistem; layar domain lain diuji di tes domainnya. */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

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

    private function user(string $role, bool $active = true): User
    {
        return $this->userWith($role, $active);
    }

    public function test_admin_can_open_every_system_screen(): void
    {
        $this->actingAs($this->user('admin'));

        foreach (['/admin', '/admin/site-settings', '/admin/users', '/admin/users/create', '/admin/roles', '/admin/roles/create', '/admin/activity-log'] as $page) {
            $this->get($page)->assertOk();
        }
    }

    public function test_editor_cannot_manage_users_or_settings(): void
    {
        $this->actingAs($this->user('editor'));

        $this->get('/admin')->assertOk();
        $this->get('/admin/users')->assertForbidden();
        $this->get('/admin/roles')->assertForbidden();
        $this->get('/admin/activity-log')->assertForbidden();
        $this->get('/admin/site-settings')->assertForbidden();
    }

    public function test_inactive_user_and_guest_are_kept_out(): void
    {
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/users')->assertRedirect('/admin/login');

        $this->actingAs($this->user('admin', active: false));
        $this->get('/admin/users')->assertRedirect('/admin/login');
        $this->assertGuest();
    }

    public function test_admin_can_update_site_settings(): void
    {
        $this->actingAs($this->user('admin'));

        $this->get('/admin/site-settings')->assertInertia(fn (Assert $page) => $page->component('admin/system/site-settings/form')->has('settings.company_name'));
        $this->put('/admin/site-settings', [
            'company_name' => 'PT KMS Baru', 'whatsapp' => '6281200000000', 'email' => 'kms@example.test', 'hero_title' => ['id' => 'Judul', 'en' => null],
        ])->assertSessionHasNoErrors()->assertSessionHas('success');

        $this->assertSame('PT KMS Baru', Setting::get()['company_name']);
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.name', 'PT KMS Baru'));
    }

    public function test_an_invalid_whatsapp_number_is_rejected(): void
    {
        $this->actingAs($this->user('admin'));

        $this->put('/admin/site-settings', ['company_name' => 'X', 'email' => 'a@example.test', 'whatsapp' => '08123', 'hero_title' => ['id' => 'J']])->assertSessionHasErrors('whatsapp');
    }
}
