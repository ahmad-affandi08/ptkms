<?php

use App\Domain\Mobile\Http\Controllers\PersetujuanController;
use App\Domain\Mobile\Http\Controllers\PersetujuanFeed;
use Illuminate\Support\Facades\Route;

// Kotak masuk persetujuan atasan: daftar gabungan yang menunggu keputusan pengguna, detail, dan setujui / tolak (atau kembalikan).
$kinds = implode('|', PersetujuanFeed::DETAIL_KINDS);

Route::get('persetujuan', [PersetujuanController::class, 'index'])->name('persetujuan.index');
Route::get('persetujuan/{kind}/{id}', [PersetujuanController::class, 'show'])->where('kind', $kinds)->whereNumber('id')->name('persetujuan.show');
Route::post('persetujuan/{kind}/{id}/setujui', [PersetujuanController::class, 'approve'])->where('kind', $kinds)->whereNumber('id')->name('persetujuan.approve');
Route::post('persetujuan/{kind}/{id}/tolak', [PersetujuanController::class, 'reject'])->where('kind', $kinds)->whereNumber('id')->name('persetujuan.reject');
