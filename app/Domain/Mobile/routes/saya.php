<?php

use App\Domain\Mobile\Http\Controllers\SayaController;
use Illuminate\Support\Facades\Route;

Route::get('saya', [SayaController::class, 'index'])->name('saya');
Route::get('notifikasi', [SayaController::class, 'notifications'])->name('notifikasi');
Route::post('notifikasi/baca', [SayaController::class, 'read'])->name('notifikasi.read');
