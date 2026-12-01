<?php

namespace Tests\Feature;

use App\Filament\Resources\ServiceReportResource;
use App\Models\ServiceReport;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword;
use Filament\Auth\Pages\PasswordReset\RequestPasswordReset;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Aplikasi dinyalakan dengan ADMIN_DOMAIN terisi (seperti produksi, dashboard.kmsidn.com). Panel dibangun saat boot,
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
        foreach (['putenv' => null, '_ENV' => null, '_SERVER' => null] as $kind => $_) {
            $kind === 'putenv' ? putenv('ADMIN_DOMAIN='.self::ADMIN) : ($GLOBALS[$kind]['ADMIN_DOMAIN'] = self::ADMIN);
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        putenv('ADMIN_DOMAIN');
        unset($_ENV['ADMIN_DOMAIN'], $_SERVER['ADMIN_DOMAIN']);
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_panel_lives_at_the_root_of_the_admin_domain(): void
    {
        $this->get('http://'.self::ADMIN.'/login')->assertOk();
        $this->get('http://'.self::ADMIN.'/')->assertRedirect('http://'.self::ADMIN.'/login');

        $this->actingAs($this->user(User::ROLE_ADMIN));
        $this->get('http://'.self::ADMIN.'/')->assertOk()->assertSee('Dasbor');
        $this->get('http://'.self::ADMIN.'/service-reports')->assertOk();
        $this->get('http://'.self::ADMIN.'/users')->assertOk();
    }

    public function test_public_site_is_not_served_on_the_admin_domain_but_still_on_the_site_domain(): void
    {
        foreach (['/kontak', '/produk', '/sitemap.xml', '/about'] as $path) {
            $this->get('http://'.self::ADMIN.$path)->assertNotFound();
        }
        $this->get(self::SITE.'/kontak')->assertOk();
        $this->get(self::SITE.'/produk')->assertOk();
    }

    /** @return array{string, string} host dan path; port diabaikan karena APP_URL tes memakai :8000 sedangkan produksi tidak. */
    private function hostAndPath(string $url): array
    {
        return [(string) parse_url($url, PHP_URL_HOST), (string) parse_url($url, PHP_URL_PATH)];
    }

    public function test_generated_links_point_to_the_admin_domain(): void
    {
        $report = ServiceReport::factory()->create();

        $this->assertSame([self::ADMIN, "/service-reports/{$report->id}/edit"], $this->hostAndPath(ServiceReportResource::getUrl('edit', ['record' => $report])));
        $this->assertSame([self::ADMIN, "/service-reports/{$report->id}/pdf"], $this->hostAndPath(route('service-reports.pdf', $report)));
        $this->assertSame([self::ADMIN, '/service-reports'], $this->hostAndPath(ServiceReportResource::getUrl('index')));
    }

    public function test_technician_lands_on_the_reports_after_login_and_roles_are_still_enforced(): void
    {
        $this->actingAs($this->user(User::ROLE_TECHNICIAN))->get('http://'.self::ADMIN.'/')->assertRedirect('http://'.self::ADMIN.'/service-reports');
        $this->get('http://'.self::ADMIN.'/users')->assertForbidden();
        $this->get('http://'.self::ADMIN.'/products')->assertForbidden();
    }

    public function test_pdf_route_follows_the_admin_domain_and_keeps_its_access_rules(): void
    {
        $report = ServiceReport::factory()->create();

        $this->get('http://'.self::ADMIN."/service-reports/{$report->id}/pdf")->assertRedirect('http://'.self::ADMIN.'/login');
        $this->actingAs($this->user(User::ROLE_EDITOR))->get('http://'.self::ADMIN."/service-reports/{$report->id}/pdf")->assertForbidden();
        $this->get(self::SITE."/admin/service-reports/{$report->id}/pdf")->assertNotFound();
    }

    public function test_password_reset_email_links_to_the_admin_domain(): void
    {
        Notification::fake();
        $user = $this->user(User::ROLE_TECHNICIAN);

        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => $user->email])->call('request')->assertHasNoFormErrors();

        Notification::assertSentTo($user, ResetPassword::class, fn (ResetPassword $n) => $this->hostAndPath($n->url)[0] === self::ADMIN);
    }
}
