<?php

use App\Domain\Mobile\Http\Controllers\PengumumanController;
use Illuminate\Support\Facades\Route;

// Pengumuman perusahaan yang masih berlaku, dibaca semua pengguna aplikasi.
Route::get('pengumuman', [PengumumanController::class, 'index'])->name('pengumuman');
