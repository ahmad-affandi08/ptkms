<?php

use App\Domain\System\Http\Controllers\ActivityLogController;
use App\Domain\System\Http\Controllers\RoleController;
use App\Domain\System\Http\Controllers\SiteSettingsController;
use App\Domain\System\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

// Dimuat DomainProvider dengan awalan/domain admin, middleware web+auth+admin, dan nama admin.system.*
Route::middleware('can_any:pengguna.kelola,pengguna.kelola-teknisi')->group(function () {
    Route::resource('users', UserController::class)->except('show');
    Route::post('users/{user}/toggle', [UserController::class, 'toggle'])->whereNumber('user')->name('users.toggle');
});

Route::middleware('can:peran.kelola')->group(function () {
    Route::resource('roles', RoleController::class)->except('show');
});

Route::get('activity-log', ActivityLogController::class)->middleware('can:audit.lihat')->name('activity-log.index');

Route::middleware('can:pengaturan.kelola')->group(function () {
    Route::get('site-settings', [SiteSettingsController::class, 'index'])->name('site-settings.index');
    Route::put('site-settings', [SiteSettingsController::class, 'update'])->name('site-settings.update');
});
