<?php

use App\Domain\Mobile\Http\Controllers\PanduanController;
use Illuminate\Support\Facades\Route;

Route::prefix('panduan')->name('panduan.')->controller(PanduanController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('cek-hp', 'check')->name('cek');
    Route::get('{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('show');
});
