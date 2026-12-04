<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\FieldService\Support\ServiceReportPdf;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Symfony\Component\Process\ExecutableFinder;
use Tests\TestCase;

class ServiceReportPdfTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Storage::fake('local');
        $this->app->register(FieldServiceServiceProvider::class);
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

    private function requireChrome(): void
    {
        $finder = new ExecutableFinder;
        $found = config('services.chrome_path') ?: collect(['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'])->first(fn ($n) => $finder->find($n));
        if (! $found || ! $finder->find('pdfunite') || ! $finder->find('pdfinfo')) {
            $this->markTestSkipped('Butuh Chrome, pdfunite dan pdfinfo untuk mencetak PDF.');
        }
    }

    private function pages(string $pdf): int
    {
        $file = tempnam(sys_get_temp_dir(), 'pdf');
        file_put_contents($file, $pdf);
        $info = Process::run(['pdfinfo', $file])->output();
        unlink($file);
        preg_match('/Pages:\s+(\d+)/', $info, $m);

        return (int) ($m[1] ?? 0);
    }

    public function test_report_prints_to_a_two_page_pdf_for_admin_and_download_flag_sets_attachment(): void
    {
        $this->requireChrome();
        $report = ServiceReport::factory()->create(['details' => ['carried_by' => 'Andi', 'job_info' => ['repair']]]);

        $this->actingAs($this->user('service_admin'));
        $inline = $this->get(route('service-reports.pdf', $report))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $inline->getContent());
        $this->assertSame(2, $this->pages($inline->getContent()));
        $this->assertStringContainsString('inline', $inline->headers->get('Content-Disposition'));

        $download = $this->get(route('service-reports.pdf', ['report' => $report, 'download' => 1]))->assertOk();
        $this->assertStringContainsString('attachment', $download->headers->get('Content-Disposition'));
        $this->assertStringContainsString("Service Report {$report->dispatch_no}.pdf", $download->headers->get('Content-Disposition'));
    }

    public function test_pdf_is_made_when_home_is_not_writable_like_inside_php_fpm(): void
    {
        $this->requireChrome();
        // Di PHP-FPM, HOME = /var/www (tidak bisa ditulis): crash handler Chrome gagal start dan Chrome mati (SIGTRAP).
        $before = getenv('HOME');
        putenv('HOME=/nonexistent/fpm');

        try {
            $pdf = (new ServiceReportPdf(ServiceReport::factory()->create()))->render();
        } finally {
            putenv($before === false ? 'HOME' : "HOME={$before}");
        }

        $this->assertSame(2, $this->pages($pdf));
    }

    private function jpeg(int $w, int $h, int $quality = 90): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefill($im, 0, 0, (int) imagecolorallocate($im, 30, 120, 200));
        imagefilledellipse($im, intdiv($w, 2), intdiv($h, 2), intdiv($w, 2), intdiv($h, 2), (int) imagecolorallocate($im, 240, 200, 30));
        ob_start();
        imagejpeg($im, null, $quality);

        return (string) ob_get_clean();
    }

    public function test_evidence_photos_are_shrunk_for_the_pdf_but_never_enlarged(): void
    {
        $big = ServiceReportPdf::thumbnail($this->jpeg(2400, 1600));
        $this->assertNotNull($big);
        $this->assertSame([600, 400], array_slice(getimagesizefromstring($big), 0, 2));

        $small = ServiceReportPdf::thumbnail($this->jpeg(120, 80));
        $this->assertSame([120, 80], array_slice(getimagesizefromstring((string) $small), 0, 2), 'foto kecil tidak diperbesar');

        $this->assertNull(ServiceReportPdf::thumbnail('bukan gambar'), 'bukan gambar -> pakai berkas asli');
    }

    public function test_photo_orientation_from_exif_is_kept_when_shrinking(): void
    {
        if (! function_exists('exif_read_data')) {
            $this->markTestSkipped('Butuh ekstensi exif.');
        }
        // Foto 400x200 dengan EXIF Orientation=6 (harus diputar 90 derajat -> 200x400 sebelum diperkecil).
        $jpeg = $this->jpeg(400, 200);
        $tiff = "II*\x00\x08\x00\x00\x00".pack('v', 1).pack('vvVv', 0x0112, 3, 1, 6)."\x00\x00".pack('V', 0);
        $app1 = "\xFF\xE1".pack('n', 2 + 6 + strlen($tiff))."Exif\x00\x00".$tiff;
        $withExif = substr($jpeg, 0, 2).$app1.substr($jpeg, 2);

        $out = ServiceReportPdf::thumbnail($withExif, 1000);

        $this->assertSame([200, 400], array_slice(getimagesizefromstring((string) $out), 0, 2));
    }

    public function test_pdf_with_a_large_photo_is_made_and_stays_small(): void
    {
        $this->requireChrome();
        // Foto berisik tidak terkompresi baik, seperti foto kamera sungguhan (jutaan piksel, beberapa MB).
        $im = imagecreatetruecolor(1800, 1200);
        mt_srand(7);
        for ($x = 0; $x < 1800; $x++) {
            for ($y = 0; $y < 1200; $y++) {
                imagesetpixel($im, $x, $y, mt_rand(0, 0xFFFFFF));
            }
        }
        $file = tempnam(sys_get_temp_dir(), 'photo').'.jpg';
        imagejpeg($im, $file, 95);
        $this->assertGreaterThan(2_000_000, filesize($file), 'premis tes: foto asli besar');

        $report = ServiceReport::factory()->create();
        $report->addMedia($file)->preservingOriginal()->toMediaCollection('before');

        $pdf = (new ServiceReportPdf($report->fresh()))->render();

        $this->assertSame(2, $this->pages($pdf));
        $this->assertLessThan(1_500_000, strlen($pdf), 'foto diperkecil sebelum masuk PDF');
        unlink($file);
    }

    public function test_private_report_photos_are_served_only_through_signed_urls(): void
    {
        // Form laporan menampilkan foto lewat URL bertanda tangan di /storage/...; di server, Nginx harus meneruskan
        // alamat itu ke Laravel (lihat README), kalau tidak foto tampil sebagai "berkas 6 KB" (halaman 404).
        $report = ServiceReport::factory()->create();
        $file = tempnam(sys_get_temp_dir(), 'photo').'.jpg';
        file_put_contents($file, $this->jpeg(300, 200));
        $media = $report->addMedia($file)->preservingOriginal()->toMediaCollection('before');
        $path = $media->id.'/'.$media->file_name;
        // Sama seperti disk lokal asli (disk palsu di tes membuat bentuk URL lain).
        $signed = fn ($expires) => URL::temporarySignedRoute('storage.local', $expires, ['path' => $path], absolute: false);

        $this->get($signed(now()->addMinutes(5)))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertContains($this->get("/storage/{$path}")->status(), [403, 404], 'tanpa tanda tangan tidak boleh bisa dibuka');
        $this->assertContains($this->get($signed(now()->subMinute()))->status(), [403, 404], 'tanda tangan kedaluwarsa ditolak');
        unlink($file);
    }

    public function test_pdf_attachments_are_appended_after_the_report(): void
    {
        $this->requireChrome();
        $source = ServiceReport::factory()->create();
        $twoPages = (new ServiceReportPdf($source))->render();
        $file = tempnam(sys_get_temp_dir(), 'att').'.pdf';
        file_put_contents($file, $twoPages);

        $report = ServiceReport::factory()->create();
        $report->addMedia($file)->preservingOriginal()->toMediaCollection('attachments');

        $this->assertSame(4, $this->pages((new ServiceReportPdf($report->fresh()))->render()));
        unlink($file);
    }

    public function test_access_follows_the_same_rules_as_the_panel(): void
    {
        $tech = $this->user('technician');
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);
        $other = ServiceReport::factory()->create();

        $this->get(route('service-reports.pdf', $mine))->assertRedirect('/admin/login');

        $this->actingAs($this->user('editor'))->get(route('service-reports.pdf', $mine))->assertForbidden();

        $this->actingAs($tech)->get(route('service-reports.pdf', $other))->assertNotFound();
    }

    public function test_technician_can_print_own_report(): void
    {
        $this->requireChrome();
        $tech = $this->user('technician');
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id]);

        $this->actingAs($tech)->get(route('service-reports.pdf', $mine))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_only_png_signatures_are_accepted(): void
    {
        $report = ServiceReport::factory()->create();
        $this->actingAs($this->user('service_admin'));
        $save = fn (string $signature) => $this->put(route('admin.field-service.service-reports.update', $report->id), [
            'opened_at' => '2026-12-04 08:30:00', 'customer_name' => 'RS', 'device_name' => 'ECG', 'complaint' => 'x',
            'details' => ['carried_signature' => $signature],
        ]);

        $save('javascript:alert(1)')->assertSessionHasErrors('details.carried_signature');

        $save('data:image/png;base64,iVBORw0KGgo=')->assertSessionHasNoErrors();
    }
}
