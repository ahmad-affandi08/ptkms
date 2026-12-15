<?php

use App\Domain\Mobile\Http\Controllers\JadwalController;
use Illuminate\Support\Facades\Route;

// Jadwal kerja 14 hari ke depan untuk karyawan.
Route::get('jadwal', [JadwalController::class, 'index'])->name('jadwal');
