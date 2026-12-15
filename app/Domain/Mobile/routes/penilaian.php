<?php

use App\Domain\Mobile\Http\Controllers\PenilaianController;
use Illuminate\Support\Facades\Route;

// Penilaian kinerja: daftar tugas menilai dan hasil sendiri, lembar, kirim, dan tandai dibaca.
Route::get('penilaian', [PenilaianController::class, 'index'])->name('penilaian.index');
Route::get('penilaian/{review}', [PenilaianController::class, 'show'])->whereNumber('review')->name('penilaian.show');
Route::post('penilaian/{review}', [PenilaianController::class, 'submit'])->whereNumber('review')->name('penilaian.submit');
Route::post('penilaian/{review}/baca', [PenilaianController::class, 'acknowledge'])->whereNumber('review')->name('penilaian.ack');
