<?php

use App\Domain\Mobile\Http\Controllers\DinasController;
use Illuminate\Support\Facades\Route;

// Perjalanan dinas milik karyawan: ringkasan, uang muka, bukti, dan pertanggungjawaban. Pengajuan dinas baru hanya di versi lengkap.
// Nama parameter `business_trip` wajib sama dengan rute desktop: SettlementRequest membacanya.
Route::get('dinas/{business_trip}', [DinasController::class, 'show'])->whereNumber('business_trip')->name('dinas.show');
Route::get('dinas/{business_trip}/pertanggungjawaban', [DinasController::class, 'settlement'])->whereNumber('business_trip')->name('dinas.settlement');
Route::put('dinas/{business_trip}/pertanggungjawaban', [DinasController::class, 'saveSettlement'])->whereNumber('business_trip')->name('dinas.settlement.save');
