<?php

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/** Daftar ID untuk README dan tangkapan layar. */
$ID = [];
/** Pengguna demo menurut kunci. */
$U = [];

/** Jam dinding WIB menjadi "sekarang" (UTC di dalamnya): tanggal dokumen, nomor, dan stempel mengikuti. */
function at(string $wib): Carbon
{
    $t = Carbon::parse($wib, 'Asia/Jakarta')->utc();
    Carbon::setTestNow($t);

    return $t;
}

function as_(User $user): User
{
    Auth::setUser($user);

    return $user;
}

/** Gambar PNG/JPEG kecil (nota, kode QR, tanda tangan) sebagai berkas unggahan. */
function fakeImage(string $label, string $type = 'jpg'): UploadedFile
{
    $path = sys_get_temp_dir().'/demo-'.md5($label.microtime()).'.'.$type;
    $im = imagecreatetruecolor(240, 160);
    imagefill($im, 0, 0, imagecolorallocate($im, 245, 245, 240));
    imagestring($im, 4, 10, 10, $label, imagecolorallocate($im, 40, 40, 40));
    for ($i = 0; $i < 6; $i++) {
        imageline($im, 10, 40 + $i * 18, 200 - $i * 12, 40 + $i * 18, imagecolorallocate($im, 150, 150, 150));
    }
    $type === 'png' ? imagepng($im, $path) : imagejpeg($im, $path, 80);

    return new UploadedFile($path, "$label.$type", $type === 'png' ? 'image/png' : 'image/jpeg', null, true);
}

/** Tanda tangan coretan sederhana sebagai data URL PNG (format yang dipakai laporan servis). */
function signature(string $seed): string
{
    $w = 300;
    $h = 120;
    $im = imagecreatetruecolor($w, $h);
    imagesavealpha($im, true);
    imagefill($im, 0, 0, imagecolorallocatealpha($im, 255, 255, 255, 127));
    $ink = imagecolorallocate($im, 20, 30, 90);
    imagesetthickness($im, 3);
    mt_srand(crc32($seed));
    $x = 20;
    $y = 60;
    while ($x < 270) {
        $nx = $x + mt_rand(10, 30);
        $ny = max(20, min(100, $y + mt_rand(-40, 40)));
        imageline($im, $x, $y, $nx, $ny, $ink);
        $x = $nx;
        $y = $ny;
    }
    imageline($im, 20, 98, 270, 88, $ink);
    ob_start();
    imagepng($im);

    return 'data:image/png;base64,'.base64_encode(ob_get_clean());
}

function d(string $date): CarbonImmutable
{
    return CarbonImmutable::parse($date);
}
