<?php

use App\Domain\Mobile\Http\Controllers\GudangController;
use App\Domain\Mobile\Http\Controllers\GudangKirimController;
use App\Domain\Mobile\Http\Controllers\GudangStokController;
use App\Domain\Mobile\Http\Controllers\GudangTerimaController;
use Illuminate\Support\Facades\Route;

// Gudang di ponsel: izin per bagian sama dengan layar desktopnya (barang dan penerimaan: stok; surat jalan: pengiriman atau stok.lihat; tulis: stok.kelola / pengiriman.kelola).
Route::middleware('can_any:stok.lihat,stok.kelola,pengiriman.kelola')->prefix('gudang')->name('gudang.')->group(function () {
    Route::get('/', [GudangController::class, 'index'])->name('index');

    Route::middleware('can_any:stok.lihat,stok.kelola')->group(function () {
        Route::get('cek', [GudangStokController::class, 'index'])->name('stok.index');
        Route::get('cek/{item}', [GudangStokController::class, 'show'])->whereNumber('item')->name('stok.show');
        Route::get('terima', [GudangTerimaController::class, 'index'])->name('terima.index');
        Route::get('terima/{receipt}', [GudangTerimaController::class, 'show'])->whereNumber('receipt')->name('terima.show');
    });

    Route::middleware('can:stok.kelola')->group(function () {
        Route::put('terima/{receipt}', [GudangTerimaController::class, 'update'])->whereNumber('receipt')->name('terima.update');
        Route::post('terima/{receipt}/posting', [GudangTerimaController::class, 'post'])->whereNumber('receipt')->name('terima.post');
        Route::post('terima/pesanan/{order}', [GudangTerimaController::class, 'receive'])->whereNumber('order')->middleware('can:pembelian.kelola')->name('terima.receive');
    });

    Route::middleware('can_any:pengiriman.kelola,stok.lihat')->group(function () {
        Route::get('kirim', [GudangKirimController::class, 'index'])->name('kirim.index');
        Route::get('kirim/{delivery}', [GudangKirimController::class, 'show'])->whereNumber('delivery')->name('kirim.show');
        Route::post('kirim/{delivery}/kirim', [GudangKirimController::class, 'ship'])->whereNumber('delivery')->middleware('can:pengiriman.kelola')->name('kirim.ship');
    });
});
