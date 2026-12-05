<?php

namespace Tests\Feature;

use App\Domain\Purchasing\Models\Supplier;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Inertia\Support\SessionKey;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Hasil audit keamanan: riwayat peramban terenkripsi, header keamanan, log audit tanpa rekening pemasok, dan peringatan Turnstile. */
class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_admin_pages_encrypt_the_browser_history_but_the_public_site_does_not(): void
    {
        $user = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);

        // Publik dulu: ResponseFactory Inertia bertahan sepanjang satu proses tes, sedangkan di produksi tiap request memulai dari awal.
        $this->get('/tentang')->assertOk();
        $this->assertFalse($this->get('/tentang')->viewData('page')['encryptHistory'] ?? false, 'situs publik ber-SSR tidak dienkripsi');

        $admin = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
        $this->assertTrue($admin->viewData('page')['encryptHistory'] ?? false);
    }

    public function test_logging_out_clears_the_browser_history_on_the_next_page(): void
    {
        $user = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);

        $this->actingAs($user)->post(route('admin.logout'))->assertRedirect(route('admin.login'))->assertSessionHas(SessionKey::CLEAR_HISTORY, true);
    }

    public function test_every_page_carries_the_basic_security_headers(): void
    {
        foreach (['/', route('admin.login')] as $url) {
            $this->get($url)->assertHeader('X-Frame-Options', 'SAMEORIGIN')
                ->assertHeader('X-Content-Type-Options', 'nosniff')
                ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        }
        $this->get('https://kmsidn.test/')->assertHeader('Strict-Transport-Security', 'max-age=31536000');
    }

    public function test_the_supplier_bank_account_never_reaches_the_audit_log(): void
    {
        $supplier = Supplier::create(['name' => 'PT Medika Utama', 'bank_account' => '1234567890']);
        $supplier->update(['bank_account' => '9876543210', 'phone' => '021-555']);

        $logged = Activity::where('subject_type', 'supplier')->get()->map(fn (Activity $a) => json_encode($a->properties))->implode(' ');

        $this->assertStringContainsString('PT Medika Utama', $logged, 'perubahan lain tetap tercatat');
        $this->assertStringNotContainsString('bank_account', $logged);
        $this->assertStringNotContainsString('1234567890', $logged);
        $this->assertStringNotContainsString('9876543210', $logged);
    }

    public function test_the_contact_form_warns_in_production_when_turnstile_has_no_secret(): void
    {
        config(['services.turnstile.secret_key' => null]);
        $this->app->detectEnvironment(fn () => 'production');
        $this->assertTrue(app()->isProduction());
        // Di lingkungan 'production' pelindung CSRF aktif (tidak lagi dianggap tes); yang diuji di sini hanya peringatan pengontrol.
        $this->withoutMiddleware();
        Log::spy();

        $response = $this->post('/kontak', ['name' => 'dr. Rina', 'institution' => 'RS Sehat', 'email' => 'rina@example.com', 'phone' => '0812 3456 7890', 'topic' => 'quotation', 'message' => 'Mohon penawaran 2 unit patient monitor.']);
        $response->assertSessionHasNoErrors();

        $response->assertSessionHas('success');
        Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => str_contains($message, 'TURNSTILE_SECRET_KEY'))->once();
    }
}
