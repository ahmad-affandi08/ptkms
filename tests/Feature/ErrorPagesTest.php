<?php

namespace Tests\Feature;

use App\Support\ChromePdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Tests\TestCase;

/** Halaman galat yang ramah (403, 404, 419, 500, PDF gagal) dan perilakunya untuk kunjungan Inertia dan JSON. */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.debug' => false]); // di produksi halaman galat Laravel yang dipakai, bukan halaman debug
        Route::middleware('web')->group(function () {
            Route::get('/_t403', fn () => abort(403));
            Route::post('/_t403', fn () => abort(403));
            Route::post('/_t404', fn () => abort(404));
            Route::post('/_t500', fn () => throw new \RuntimeException('rahasia internal'));
            Route::post('/_t419', fn () => throw new TokenMismatchException);
            Route::get('/_tpdf', fn () => response(ChromePdf::render('<p>x</p>')));
        });
    }

    public function test_the_standard_error_pages_are_friendly_and_leak_nothing(): void
    {
        $this->get('/tidak-ada-halaman')->assertNotFound()->assertSee('Halaman tidak ditemukan')->assertSee('Ke beranda')->assertDontSee('Symfony');
        $this->get('/_t403')->assertForbidden()->assertSee('Akses ditolak');
        $this->post('/_t500')->assertStatus(500)->assertSee('Terjadi kesalahan di server')->assertDontSee('rahasia internal');
    }

    public function test_json_requests_keep_their_json_errors(): void
    {
        $this->getJson('/tidak-ada-halaman')->assertNotFound()->assertJsonStructure(['message']);
        $this->postJson('/_t403')->assertForbidden()->assertJsonStructure(['message']);
    }

    public function test_an_expired_session_returns_to_the_page_with_a_message(): void
    {
        $this->from('/kontak')->post('/_t419')->assertRedirect('/kontak')->assertSessionHas('error', fn ($m) => str_contains($m, 'kedaluwarsa'));
    }

    public function test_inertia_visits_never_show_error_html_in_a_modal(): void
    {
        $headers = ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) Inertia::getVersion()];

        // Kunjungan GET dimuat ulang penuh supaya halaman galat tampil utuh.
        $this->get('/_t403', $headers)->assertStatus(409)->assertHeader('X-Inertia-Location', url('/_t403'));

        // Aksi kembali ke halaman asal dengan pesan yang sesuai galatnya.
        $this->from('/kontak')->post('/_t403', [], $headers)->assertRedirect('/kontak')->assertSessionHas('error', 'Anda tidak berhak melakukan aksi ini.');
        $this->from('/kontak')->post('/_t404', [], $headers)->assertRedirect('/kontak')->assertSessionHas('error', 'Data tidak ditemukan atau sudah dihapus.');
        $this->from('/kontak')->post('/_t500', [], $headers)->assertRedirect('/kontak')->assertSessionHas('error', fn ($m) => str_contains($m, 'kesalahan di server') && ! str_contains($m, 'rahasia'));
    }

    public function test_a_failed_pdf_shows_a_friendly_page_instead_of_a_server_error(): void
    {
        config(['services.chrome_path' => '/bin/false']); // berjalan tapi tidak menghasilkan berkas PDF

        $this->get('/_tpdf')->assertStatus(503)->assertSee('PDF belum bisa dibuat')->assertDontSee('/bin/false');
        $this->getJson('/_tpdf')->assertStatus(503)->assertJson(['message' => 'PDF belum bisa dibuat. Coba lagi sebentar lagi.']);
    }
}
