<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\ExecutableFinder;

/** HTML ke PDF A4 lewat Chrome headless; dipakai laporan servis, penawaran, surat jalan, dan faktur. */
final class ChromePdf
{
    /** PDF bytes dari HTML. */
    public static function render(string $html): string
    {
        $dir = sys_get_temp_dir().'/pdf-'.Str::random(16);
        File::makeDirectory($dir, 0700, true);

        try {
            File::put("$dir/doc.html", $html);
            self::print("$dir/doc.html", "$dir/doc.pdf", $dir);

            return File::get("$dir/doc.pdf");
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public static function print(string $htmlPath, string $pdfPath, string $dir): void
    {
        $binary = config('services.chrome_path') ?: self::find();
        $home = "$dir/home";
        File::ensureDirectoryExists($home, 0700);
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
                "--print-to-pdf=$pdfPath", "file://$htmlPath",
            ]);
        } catch (ProcessSignaledException $e) {
            throw new RuntimeException("Chrome mati (signal {$e->getSignal()}): ".trim($e->getProcess()->getErrorOutput()), 0, $e);
        }

        if (! is_file($pdfPath)) {
            throw new RuntimeException('Chrome gagal membuat PDF: '.trim($run->errorOutput()));
        }
    }

    private static function find(): string
    {
        $finder = new ExecutableFinder;
        foreach (['chromium', 'chromium-browser', 'google-chrome', 'google-chrome-stable'] as $name) {
            if ($path = $finder->find($name)) {
                return $path;
            }
        }

        throw new RuntimeException('Chrome/Chromium tidak ditemukan. Pasang atau isi CHROME_PATH di .env.');
    }
}
