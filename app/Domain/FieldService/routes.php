<?php

use App\Domain\FieldService\Http\Controllers\PartnerController;
use App\Domain\FieldService\Http\Controllers\PartnerLocationController;
use App\Domain\FieldService\Http\Controllers\ServiceRecapController;
use App\Domain\FieldService\Http\Controllers\ServiceReportController;
use Illuminate\Support\Facades\Route;

// Laporan servis: pengelola (servis.kelola) membuat dan menugaskan; teknisi (servis.kerjakan) hanya mengerjakan yang ditugaskan kepadanya.
Route::prefix('service-reports')->name('service-reports.')->controller(ServiceReportController::class)->group(function () {
    Route::middleware('can:servis.kelola')->group(function () {
        Route::get('create', 'create')->name('create');
        Route::get('recap', ServiceRecapController::class)->name('recap');
        Route::post('/', 'store')->name('store');
        Route::post('{serviceReport}/assign', 'assign')->whereNumber('serviceReport')->name('assign');
        Route::post('{serviceReport}/reopen', 'reopen')->whereNumber('serviceReport')->name('reopen');
    });
    Route::delete('{serviceReport}', 'destroy')->whereNumber('serviceReport')->middleware('can:servis.hapus')->name('destroy');

    Route::middleware('can_any:servis.kelola,servis.kerjakan')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('survey-qr', 'surveyQr')->name('survey-qr');
        Route::get('{serviceReport}', 'show')->whereNumber('serviceReport')->name('show');
        Route::get('{serviceReport}/edit', 'edit')->whereNumber('serviceReport')->name('edit');
        Route::put('{serviceReport}', 'update')->whereNumber('serviceReport')->name('update');
        Route::post('{serviceReport}/progress', 'progress')->whereNumber('serviceReport')->name('progress');
        Route::post('{serviceReport}/media', 'storeMedia')->whereNumber('serviceReport')->name('media.store');
        Route::delete('{serviceReport}/media/{media}', 'destroyMedia')->whereNumber(['serviceReport', 'media'])->name('media.destroy');
    });
});

// Mitra rumah sakit + peta.
Route::middleware('can:servis.kelola')->group(function () {
    Route::resource('partner-locations', PartnerLocationController::class)->except(['show']);
});

// Brand & klien (logo di situs publik): konten situs.
Route::middleware('can:konten.kelola')->group(function () {
    Route::resource('partners', PartnerController::class)->except(['show']);
    Route::post('partners/{partner}/toggle', [PartnerController::class, 'toggle'])->whereNumber('partner')->name('partners.toggle');
});
