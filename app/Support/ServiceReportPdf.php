<?php

namespace App\Support;

use App\Models\ServiceReport;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\ExecutableFinder;

/**
 * Cetak laporan servis ke PDF A4 dua halaman lewat Chrome headless, lalu menggabungkan lampiran PDF di belakangnya
 * (sama seperti aplikasi lama: halaman 1 detail, halaman 2 material, bukti foto, tanda tangan, survei).
 * Butuh Chrome/Chromium dan `pdfunite` (poppler-utils) di server.
 */
class ServiceReportPdf
{
    public const SURVEY_URL = 'https://docs.google.com/forms/d/e/1FAIpQLSdyNgH3_wVZnAnh-g5AF6g9QYWH-p6TYvAE_nz55DGlqqp8lw/viewform';

    private const MAX_EVIDENCE = 6;

    private const MAX_TOOLS = 6;

    public function __construct(private ServiceReport $report) {}

    public static function filename(ServiceReport $report): string
    {
        return "Service Report {$report->dispatch_no}.pdf";
    }

    /** PDF bytes */
    public function render(): string
    {
        $dir = sys_get_temp_dir().'/service-report-'.Str::random(16);
        File::makeDirectory($dir, 0700, true);

        try {
            File::put("$dir/report.html", view('pdf.service-report', $this->data())->render());

            $this->chrome($dir);
            $pdfs = $this->attachmentPaths();
            $final = "$dir/report.pdf";

            if ($pdfs) {
                $final = "$dir/merged.pdf";
                $merge = Process::timeout(60)->run(['pdfunite', "$dir/report.pdf", ...$pdfs, $final]);
                if ($merge->failed() || ! is_file($final)) {
                    throw new RuntimeException('Gagal menggabungkan lampiran PDF: '.trim($merge->errorOutput()));
                }
            }

            return File::get($final);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    private function chrome(string $dir): void
    {
        $binary = config('services.chrome_path') ?: $this->findChrome();
        $home = "$dir/home";
        File::makeDirectory($home, 0700, true);
        // Cache font Chrome dipertahankan antar cetak; membangunnya ulang tiap kali memakan ±1,5 detik.
        $cache = storage_path('framework/cache/chrome');
        File::ensureDirectoryExists($cache, 0700);

        try {
            $run = Process::timeout(90)->env([
                // Di PHP-FPM HOME=/var/www tidak bisa ditulis: crash handler Chrome gagal start dan Chrome mati (SIGTRAP).
                'HOME' => $home, 'XDG_CONFIG_HOME' => "$home/.config", 'XDG_CACHE_HOME' => $cache, 'PATH' => '/usr/local/bin:/usr/bin:/bin',
            ])->run([
                $binary, '--headless=new', '--no-sandbox', '--disable-gpu', '--no-pdf-header-footer',
                '--run-all-compositor-stages-before-draw', "--user-data-dir=$dir/profile",
                "--print-to-pdf=$dir/report.pdf", "file://$dir/report.html",
            ]);
        } catch (ProcessSignaledException $e) {
            throw new RuntimeException("Chrome mati (signal {$e->getSignal()}): ".trim($e->getProcess()->getErrorOutput()), 0, $e);
        }

        if (! is_file("$dir/report.pdf")) {
            throw new RuntimeException('Chrome gagal membuat PDF: '.trim($run->errorOutput()));
        }
    }

    private function findChrome(): string
    {
        $finder = new ExecutableFinder;
        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $name) {
            if ($path = $finder->find($name)) {
                return $path;
            }
        }

        throw new RuntimeException('Chrome/Chromium tidak ditemukan. Pasang atau isi CHROME_PATH di .env.');
    }

    /** @return array<int, string> */
    private function attachmentPaths(): array
    {
        return $this->report->getMedia('attachments')
            ->filter(fn (Media $m) => $m->mime_type === 'application/pdf')
            ->map(fn (Media $m) => $m->getPath())
            ->values()->all();
    }

    /** @return array<string, mixed> */
    private function data(): array
    {
        $r = $this->report;
        $d = $r->details ?? [];
        $device = $d['device_rows'][0] ?? [];
        $start = $this->time($device['work_start'] ?? null);
        $finish = $this->time($device['work_finish'] ?? null);
        $jobs = array_map(fn ($key) => ServiceReport::JOB_TYPES[$key] ?? $key, $d['job_info'] ?? []);

        return [
            'logo' => $this->asset('logo.png'),
            'watermark' => $this->asset('watermark.png'),
            'qr' => $this->asset('survey-qr.png'),
            'surveyUrl' => self::SURVEY_URL,
            'r' => $r,
            'customer' => [
                'Dispatch No' => $r->dispatch_no,
                'Dispatch Date' => $this->date($r->opened_at),
                'Customer Name' => $r->customer_name,
                'Department' => $d['department'] ?? null,
                'Contact' => $d['customer_person'] ?? null,
                'Phone' => $r->customer_phone,
                'Email' => $d['email'] ?? null,
                'Address' => $r->customer_address,
            ],
            'equipment' => [
                'Equipment Status' => $d['equipment_status'] ?? null,
                'Product Description' => $device['description'] ?? $r->device_name,
                'Serial Number' => $device['serial_no'] ?? $r->serial_number,
                'Location' => $device['location'] ?? $r->device_location,
                'Work Start' => $start,
                'Work Finish' => $finish,
            ],
            'activity' => [
                'Activity' => implode(', ', $jobs),
                'Report Problem' => $r->complaint,
                'Identified Problem' => $d['service_description'] ?? null,
                'Solution' => $d['conclusion'] ?? null,
                'Close Date' => $this->date($r->completed_at),
                'Field Engineer' => $d['carried_by'] ?? null,
            ],
            'labor' => [
                'Date' => $this->date($d['carried_date'] ?? null),
                'Type' => $jobs[0] ?? 'Maintenance',
                'Hours' => ($start && $finish) ? "$start - $finish" : ($start ?: $finish ?: '-'),
                'Total' => $this->total($start, $finish),
            ],
            'engineer' => $d['carried_by'] ?? $d['customer_person'] ?? null,
            'laborDate' => $this->date($d['carried_date'] ?? null),
            'tools' => array_slice($d['tools'] ?? [], 0, self::MAX_TOOLS) ?: [[]],
            'spareparts' => ($d['spareparts'] ?? []) ?: [[]],
            'before' => $this->evidence('before'),
            'after' => $this->evidence('after'),
            'recommendation' => $d['recommendation'] ?? null,
            'signatures' => [
                'Engineer Signature' => ['name' => $d['carried_by'] ?? null, 'image' => $this->png($d['carried_signature'] ?? null), 'date' => $this->date($d['carried_date'] ?? null)],
                'Customer Signature' => ['name' => $d['approved_by'] ?? null, 'image' => $this->png($d['approved_signature'] ?? null), 'date' => $this->date($d['approved_date'] ?? null)],
            ],
        ];
    }

    /** "01 Dec 2026", seperti toLocaleDateString("en-GB") di aplikasi lama; "-" bila kosong. */
    private function date(CarbonInterface|string|null $value): string
    {
        if (blank($value)) {
            return '-';
        }

        try {
            return ($value instanceof CarbonInterface ? $value : now()->parse($value))->format('d M Y');
        } catch (\Throwable) {
            return (string) $value;
        }
    }

    private function time(?string $value): ?string
    {
        return blank($value) ? null : substr($value, 0, 5);
    }

    private function total(?string $start, ?string $finish): string
    {
        if (! $start || ! $finish) {
            return '-';
        }

        [$sh, $sm] = array_map('intval', explode(':', $start));
        [$eh, $em] = array_map('intval', explode(':', $finish));
        $diff = ($eh * 60 + $em) - ($sh * 60 + $sm);

        return $diff > 0 ? sprintf('%02d:%02d', intdiv($diff, 60), $diff % 60) : '-';
    }

    private function asset(string $file): string
    {
        return 'data:image/png;base64,'.base64_encode(File::get(resource_path("report/$file")));
    }

    /** Hanya PNG data URL yang sah yang masuk ke <img>; selain itu dianggap tidak ada tanda tangan. */
    private function png(?string $value): ?string
    {
        return $value && preg_match('#^data:image/png;base64,[A-Za-z0-9+/=]+$#', $value) ? $value : null;
    }

    /** @return array<int, string> data URL foto bukti, maksimal enam seperti halaman cetak lama. */
    private function evidence(string $collection): array
    {
        return $this->report->getMedia($collection)->take(self::MAX_EVIDENCE)->map(function (Media $m) {
            $bytes = File::get($m->getPath());
            $thumb = self::thumbnail($bytes);

            return $thumb !== null ? 'data:image/jpeg;base64,'.base64_encode($thumb) : "data:{$m->mime_type};base64,".base64_encode($bytes);
        })->values()->all();
    }

    /**
     * Foto bukti tampil sebagai gambar kecil di PDF, jadi Chrome cukup diberi versi 600 px (JPEG) alih-alih foto kamera
     * 3-5 MB: cetak 3x lebih cepat dan PDF ±8x lebih kecil. null = jangan perkecil (bukan gambar, atau terlalu besar
     * untuk dimuat GD dalam memory_limit); pemanggil memakai berkas aslinya, hanya lebih lambat.
     */
    public static function thumbnail(string $bytes, int $max = 600): ?string
    {
        $info = @getimagesizefromstring($bytes);
        if (! $info || ($info[0] * $info[1] * 5 + memory_get_usage()) > self::memoryLimit() * 0.8) {
            return null;
        }
        $image = @imagecreatefromstring($bytes);
        if (! $image) {
            return null;
        }

        // Foto kamera menyimpan arah putar di EXIF; JPEG hasil GD tidak, jadi putar dulu.
        $exif = $info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data') ? @exif_read_data('data://image/jpeg;base64,'.base64_encode($bytes)) : false;
        $orientation = is_array($exif) ? ($exif['Orientation'] ?? 1) : 1;
        $angle = [3 => 180, 6 => -90, 8 => 90][$orientation] ?? 0;
        $angle && ($image = imagerotate($image, $angle, 0) ?: $image);

        [$w, $h] = [imagesx($image), imagesy($image)];
        $scale = min(1, $max / max($w, $h));
        $small = imagescale($image, max(1, (int) round($w * $scale)), max(1, (int) round($h * $scale))) ?: $image;

        // JPEG tidak punya alpha: PNG transparan dialasi putih.
        $canvas = imagecreatetruecolor(imagesx($small), imagesy($small));
        imagefill($canvas, 0, 0, (int) imagecolorallocate($canvas, 255, 255, 255));
        imagecopy($canvas, $small, 0, 0, 0, 0, imagesx($small), imagesy($small));

        ob_start();
        imagejpeg($canvas, null, 80);

        return (string) ob_get_clean();
    }

    private static function memoryLimit(): int
    {
        $limit = trim((string) ini_get('memory_limit'));

        return $limit === '-1' ? PHP_INT_MAX : (int) $limit * match (strtoupper(substr($limit, -1))) {
            'G' => 1 << 30, 'M' => 1 << 20, 'K' => 1 << 10, default => 1,
        };
    }
}
