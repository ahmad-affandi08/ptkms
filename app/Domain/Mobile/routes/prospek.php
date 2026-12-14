<?php

use App\Domain\Mobile\Http\Controllers\ProspekController;
use App\Domain\Sales\SalesServiceProvider as Sales;
use Illuminate\Support\Facades\Route;

// Prospek di ponsel: izin sama dengan layar desktopnya. Ubah tahap dan tindak lanjut selesai memakai rute desktop (keduanya kembali ke layar asal).
Route::middleware('can_any:'.implode(',', Sales::CRM_ACCESS))->prefix('prospek')->name('prospek.')->controller(ProspekController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('baru', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::get('{opportunity}', 'show')->whereNumber('opportunity')->name('show');
    Route::post('{opportunity}/aktivitas', 'activity')->whereNumber('opportunity')->name('activity');
});
