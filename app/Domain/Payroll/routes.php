<?php

use App\Domain\Payroll\Http\Controllers\AdjustmentController;
use App\Domain\Payroll\Http\Controllers\CompensationController;
use App\Domain\Payroll\Http\Controllers\MyPayslipController;
use App\Domain\Payroll\Http\Controllers\PayrollComponentController;
use App\Domain\Payroll\Http\Controllers\PayrollRunController;
use App\Domain\Payroll\Http\Controllers\PayrollSettingsController;
use App\Domain\Payroll\Http\Controllers\PayslipController;
use App\Domain\Payroll\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// Nama rute admin.payroll.*; URI teratas harus unik di semua domain (semua memakai awalan /admin).

// Kelola: gaji karyawan, komponen, periode gaji, THR, dan penyesuaian.
Route::middleware('can:gaji.kelola')->group(function () {
    Route::get('payroll-compensations/{employee}/edit', [CompensationController::class, 'edit'])->name('compensations.edit');
    Route::put('payroll-compensations/{employee}', [CompensationController::class, 'update'])->name('compensations.update');
    Route::put('payroll-compensations/{employee}/opening', [CompensationController::class, 'opening'])->name('compensations.opening');

    Route::post('payroll-components', [PayrollComponentController::class, 'store'])->name('components.store');
    Route::put('payroll-components/{component}', [PayrollComponentController::class, 'update'])->name('components.update');
    Route::delete('payroll-components/{component}', [PayrollComponentController::class, 'destroy'])->name('components.destroy');

    Route::post('payroll-runs', [PayrollRunController::class, 'store'])->name('runs.store');
    Route::delete('payroll-runs/{run}', [PayrollRunController::class, 'destroy'])->name('runs.destroy');
    Route::post('payroll-runs/{run}/calculate', [PayrollRunController::class, 'calculate'])->name('runs.calculate');
    Route::post('payroll-runs/{run}/thr', [PayrollRunController::class, 'thr'])->name('runs.thr');
    Route::post('payroll-runs/{run}/adjustments', [AdjustmentController::class, 'store'])->name('runs.adjustments.store');
    Route::delete('payroll-runs/{run}/adjustments/{adjustment}', [AdjustmentController::class, 'destroy'])->name('runs.adjustments.destroy');
});

// Persetujuan dan pembayaran.
Route::middleware('can:gaji.setujui')->group(function () {
    Route::post('payroll-runs/{run}/approve', [PayrollRunController::class, 'approve'])->name('runs.approve');
    Route::post('payroll-runs/{run}/pay', [PayrollRunController::class, 'pay'])->name('runs.pay');
    Route::get('payroll-runs/{run}/bank.csv', [PayslipController::class, 'bankCsv'])->name('runs.bank-csv');
});

Route::middleware('can:gaji.pengaturan')->group(function () {
    Route::get('payroll-settings', [PayrollSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('payroll-settings', [PayrollSettingsController::class, 'update'])->name('settings.update');
});

// Lihat: periode, gaji karyawan, komponen (daftar), laporan.
Route::middleware('can:gaji.lihat')->group(function () {
    Route::get('payroll-runs', [PayrollRunController::class, 'index'])->name('runs.index');
    Route::get('payroll-runs/{run}', [PayrollRunController::class, 'show'])->name('runs.show');
    Route::get('payroll-runs/{run}/recap.csv', [PayslipController::class, 'recapCsv'])->name('runs.recap-csv');
    Route::get('payroll-compensations', [CompensationController::class, 'index'])->name('compensations.index');
    Route::get('payroll-reports/pph21', [ReportController::class, 'pph21'])->name('reports.pph21');
    Route::get('payroll-reports/pph21.csv', [ReportController::class, 'pph21Csv'])->name('reports.pph21-csv');
    Route::get('payroll-reports/bpjs', [ReportController::class, 'bpjs'])->name('reports.bpjs');
    Route::get('payroll-reports/bpjs.csv', [ReportController::class, 'bpjsCsv'])->name('reports.bpjs-csv');
    // `{recipient}` (bukan `{employee}`) supaya pengikat rute karyawan, yang membatasi daftar karyawan, tidak ikut campur.
    Route::get('payroll-reports/pph21/{recipient}/a1.pdf', [ReportController::class, 'a1'])->whereNumber('recipient')->name('reports.pph21-a1');
    Route::get('payroll-reports/spt-masa', [ReportController::class, 'sptMasa'])->name('reports.spt-masa');
    Route::get('payroll-reports/spt-masa.csv', [ReportController::class, 'sptMasaCsv'])->name('reports.spt-masa-csv');
});
Route::get('payroll-components', [PayrollComponentController::class, 'index'])->middleware('can_any:gaji.kelola,gaji.lihat')->name('components.index');

// Slip: pemegang gaji.lihat melihat semua; karyawan hanya miliknya yang periodenya sudah disetujui (dijaga pengikat rute `payslip`).
Route::get('payslips/{payslip}', [PayslipController::class, 'show'])->name('payslips.show');
Route::get('payslips/{payslip}/pdf', [PayslipController::class, 'pdf'])->name('payslips.pdf');
Route::get('my-payslips', [MyPayslipController::class, 'index'])->name('my-payslips.index');
