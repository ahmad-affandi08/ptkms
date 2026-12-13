<?php

use App\Domain\Mobile\Http\Middleware\ShareMobile;
use Illuminate\Support\Facades\Route;

// Aplikasi mobile di /m. Tiap area (beranda, absen, servis, pengajuan, dinas, slip, saya) mendaftarkan rutenya sendiri di routes/<area>.php.
Route::prefix('m')->middleware(ShareMobile::class)->group(function () {
    foreach (glob(__DIR__.'/routes/*.php') ?: [] as $file) {
        require $file;
    }
});
