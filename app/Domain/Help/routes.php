<?php

use App\Domain\Help\Http\Controllers\HelpController;
use App\Domain\Help\Http\Controllers\HelpManageController;
use Illuminate\Support\Facades\Route;

// Dimuat DomainProvider dengan awalan admin dan nama admin.help.*. Membaca: semua pengguna masuk (isi disaring per izin). Mengubah: bantuan.kelola.
Route::middleware('can:bantuan.kelola')->prefix('help-articles')->name('manage.')->controller(HelpManageController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('create', 'create')->name('create');
    Route::post('/', 'store')->name('store');
    Route::put('settings', 'settings')->name('settings');
    Route::get('{article}/edit', 'edit')->whereNumber('article')->name('edit');
    Route::put('{article}', 'update')->whereNumber('article')->name('update');
    Route::delete('{article}', 'destroy')->whereNumber('article')->name('destroy');
});

Route::prefix('help')->controller(HelpController::class)->group(function () {
    Route::get('/', 'index')->name('index');
    Route::get('context', 'context')->middleware('throttle:60,1')->name('context');
    Route::post('{slug}/feedback', 'feedback')->where('slug', '[a-z0-9-]+')->middleware('throttle:30,1')->name('feedback');
    Route::get('{slug}', 'show')->where('slug', '[a-z0-9-]+')->name('show');
});
