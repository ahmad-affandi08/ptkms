<?php

use App\Domain\Mobile\Http\Controllers\ServisController;
use Illuminate\Support\Facades\Route;

// Servis di ponsel: izin dan cakupan data sama dengan laporan servis di desktop. Unggah dan hapus foto memakai rute desktop yang sudah ada.
Route::middleware('can_any:servis.kelola,servis.kerjakan')->prefix('servis')->name('servis.')->controller(ServisController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('{serviceReport}', 'show')->whereNumber('serviceReport')->name('show');
    Route::put('{serviceReport}', 'update')->whereNumber('serviceReport')->name('update');
    Route::post('{serviceReport}/mulai', 'start')->whereNumber('serviceReport')->name('start');
    Route::post('{serviceReport}/selesai', 'finish')->whereNumber('serviceReport')->name('finish');
});
