<?php

use App\Domain\Mobile\Http\Controllers\AjuanController;
use Illuminate\Support\Facades\Route;

// Pengajuan karyawan (cuti, lembur, koreksi absensi, klaim biaya): daftar, form lembar bawah, pratinjau hitungan, detail, dan pembatalan.
Route::get('ajuan', [AjuanController::class, 'index'])->name('ajuan.index');
Route::get('ajuan/cuti/pratinjau', [AjuanController::class, 'leavePreview'])->middleware('throttle:60,1')->name('ajuan.leave.preview');
Route::get('ajuan/lembur/pratinjau', [AjuanController::class, 'overtimePreview'])->middleware('throttle:60,1')->name('ajuan.overtime.preview');
Route::post('ajuan/cuti', [AjuanController::class, 'storeLeave'])->name('ajuan.leave.store');
Route::post('ajuan/lembur', [AjuanController::class, 'storeOvertime'])->name('ajuan.overtime.store');
Route::post('ajuan/koreksi', [AjuanController::class, 'storeCorrection'])->name('ajuan.correction.store');
Route::post('ajuan/klaim', [AjuanController::class, 'storeClaim'])->name('ajuan.claim.store');
Route::post('ajuan/pinjaman', [AjuanController::class, 'storeLoan'])->name('ajuan.loan.store');
Route::get('ajuan/{kind}/{id}', [AjuanController::class, 'show'])->whereIn('kind', ['leave', 'overtime', 'correction', 'claim', 'loan'])->whereNumber('id')->name('ajuan.show');
Route::post('ajuan/{kind}/{id}/batal', [AjuanController::class, 'cancel'])->whereIn('kind', ['leave', 'overtime', 'correction', 'claim', 'loan'])->whereNumber('id')->name('ajuan.cancel');
