<?php

use App\Domain\Mobile\Http\Controllers\PushController;
use Illuminate\Support\Facades\Route;

// Langganan notifikasi push perangkat ini (dipanggil dari layar Saya dan kartu di Beranda).
Route::post('push', [PushController::class, 'store'])->middleware('throttle:30,1')->name('push.store');
Route::delete('push', [PushController::class, 'destroy'])->middleware('throttle:30,1')->name('push.destroy');
