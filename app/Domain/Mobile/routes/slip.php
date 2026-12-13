<?php

use App\Domain\Mobile\Http\Controllers\SlipController;
use Illuminate\Support\Facades\Route;

// Parameter sengaja bernama `slipId` (bukan `payslip`) supaya pengikat rute slip desktop, yang melonggarkan akses pemegang gaji.lihat, tidak ikut campur: kepemilikan diperiksa di controller.
Route::get('slip/{slipId?}', SlipController::class)->whereNumber('slipId')->name('slip');
