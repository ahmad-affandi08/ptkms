<?php

use App\Domain\Mobile\Http\Controllers\AbsenController;
use Illuminate\Support\Facades\Route;

Route::get('absen', AbsenController::class)->name('absen');
