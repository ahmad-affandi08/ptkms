<?php

use App\Domain\Mobile\Http\Controllers\DinasController;
use Illuminate\Support\Facades\Route;

// Perjalanan dinas milik karyawan: pengajuan baru, ringkasan, uang muka, bukti, dan pertanggungjawaban.
// Nama parameter `business_trip` wajib sama dengan rute desktop: BusinessTripRequest dan SettlementRequest membacanya.
Route::get('dinas/baru', [DinasController::class, 'create'])->name('dinas.create');
Route::post('dinas', [DinasController::class, 'store'])->name('dinas.store');
Route::get('dinas/{business_trip}', [DinasController::class, 'show'])->whereNumber('business_trip')->name('dinas.show');
Route::get('dinas/{business_trip}/pertanggungjawaban', [DinasController::class, 'settlement'])->whereNumber('business_trip')->name('dinas.settlement');
Route::put('dinas/{business_trip}/pertanggungjawaban', [DinasController::class, 'saveSettlement'])->whereNumber('business_trip')->name('dinas.settlement.save');
