<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\System\SystemServiceProvider;
use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Env;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/**
 * Aplikasi dinyalakan dengan ADMIN_DOMAIN terisi (seperti produksi, dashboard.kmsidn.com). Rute admin dibangun saat boot,
 * jadi env harus diatur sebelum aplikasi dibuat.
 */
class AdminDomainTest extends TestCase
{
    use RefreshDatabase;

    private const ADMIN = 'dashboard.test';

    private const SITE = 'http://kmsidn.test';

    protected bool $seed = true;

    public function createApplication()
    {
        // Pembaca env bersifat statik dan mengingat variabel yang pernah dimuatnya dari .env (mis. `ADMIN_DOMAIN=` kosong di CI); tanpa direset,
        // pemuatan .env berikutnya menimpa nilai yang diatur di sini. Superglobal ditulis langsung karena $GLOBALS['_ENV'] tidak selalu sampai ke pembaca.
        self::resetEnvRepository();
        putenv('ADMIN_DOMAIN='.self::ADMIN);
        $_ENV['ADMIN_DOMAIN'] = self::ADMIN;
        $_SERVER['ADMIN_DOMAIN'] = self::ADMIN;

        return parent::createApplication();
    }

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
        putenv('ADMIN_DOMAIN');
        unset($_ENV['ADMIN_DOMAIN'], $_SERVER['ADMIN_DOMAIN']);
        self::resetEnvRepository();
    }

    private static function resetEnvRepository(): void
    {
        (new \ReflectionProperty(Env::class, 'repository'))->setValue(null, null);
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    public function test_admin_screens_live_at_the_root_of_the_admin_domain(): void
    {
        $this->get('http://'.self::ADMIN.'/login')->assertOk();
        $this->get('http://'.self::ADMIN.'/')->assertRedirect('http://'.self::ADMIN.'/login');
        $this->get('http://'.self::ADMIN.'/users')->assertRedirect('http://'.self::ADMIN.'/login');

        $this->actingAs($this->user('admin'));
        $this->get('http://'.self::ADMIN.'/')->assertOk()->assertInertia(fn ($page) => $page->component('admin/dashboard'));
        $this->get('http://'.self::ADMIN.'/users')->assertOk()->assertInertia(fn ($page) => $page->component('admin/system/users/index'));
        $this->get('http://'.self::ADMIN.'/roles')->assertOk();
        $this->get('http://'.self::ADMIN.'/site-settings')->assertOk();
        $this->get('http://'.self::ADMIN.'/activity-log')->assertOk();
    }

    public function test_public_site_is_not_served_on_the_admin_domain_but_still_on_the_site_domain(): void
    {
        foreach (['/kontak', '/produk', '/sitemap.xml', '/about'] as $path) {
            $this->get('http://'.self::ADMIN.$path)->assertNotFound();
        }
        $this->get(self::SITE.'/kontak')->assertOk();
        $this->get(self::SITE.'/produk')->assertOk();
        // Layar admin tidak ikut terbuka di domain situs.
        $this->actingAs($this->user('admin'))->get(self::SITE.'/users')->assertNotFound();
        $this->get(self::SITE.'/admin/users')->assertNotFound();
    }

    /** @return array{string, string} host dan path; port diabaikan karena APP_URL tes memakai :8000 sedangkan produksi tidak. */
    private function hostAndPath(string $url): array
    {
        return [(string) parse_url($url, PHP_URL_HOST), (string) parse_url($url, PHP_URL_PATH)];
    }

    public function test_generated_links_point_to_the_admin_domain(): void
    {
        $this->assertSame([self::ADMIN, '/users'], $this->hostAndPath(route('admin.system.users.index')));
        $this->assertSame([self::ADMIN, '/users/7/edit'], $this->hostAndPath(route('admin.system.users.edit', 7)));
        $this->assertSame([self::ADMIN, '/site-settings'], $this->hostAndPath(route('admin.system.site-settings.index')));
        $this->assertSame([self::ADMIN, '/login'], $this->hostAndPath(route('admin.login')));
        $this->assertSame([self::ADMIN, '/service-reports/5/pdf'], $this->hostAndPath(route('service-reports.pdf', 5)));
    }

    public function test_roles_are_still_enforced_on_the_admin_domain(): void
    {
        $this->actingAs($this->user('technician'))->get('http://'.self::ADMIN.'/users')->assertForbidden();
        $this->get('http://'.self::ADMIN.'/roles')->assertForbidden();
        $this->get('http://'.self::ADMIN.'/site-settings')->assertForbidden();
        $this->get('http://'.self::ADMIN.'/activity-log')->assertForbidden();
    }

    public function test_password_reset_email_links_to_the_admin_domain(): void
    {
        Notification::fake();
        $user = $this->user('technician');

        $this->post('http://'.self::ADMIN.'/forgot-password', ['email' => $user->email])->assertSessionHas('success');

        Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $n) use ($user) {
            [$host, $path] = $this->hostAndPath((string) $n->toMail($user)->actionUrl);

            return $host === self::ADMIN && str_starts_with($path, '/reset-password/');
        });
    }
}
