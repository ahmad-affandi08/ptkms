<?php

use App\Domain\Accounting\Http\Controllers\AccountController;
use App\Domain\Accounting\Http\Controllers\AccountingSettingsController;
use App\Domain\Accounting\Http\Controllers\FinanceVoucherController;
use App\Domain\Accounting\Http\Controllers\JournalController;
use App\Domain\Accounting\Http\Controllers\ReportController;
use Illuminate\Support\Facades\Route;

// Dimuat oleh AccountingServiceProvider: awalan `admin`, nama `admin.accounting.`, middleware web+auth+admin.

Route::get('accounts', [AccountController::class, 'index'])->middleware('can_any:akuntansi.lihat,akuntansi.pengaturan')->name('accounts.index');

Route::middleware('can:akuntansi.pengaturan')->group(function () {
    Route::post('accounts/import', [AccountController::class, 'import'])->name('accounts.import');
    Route::post('accounts', [AccountController::class, 'store'])->name('accounts.store');
    Route::put('accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
    Route::delete('accounts/{account}', [AccountController::class, 'destroy'])->name('accounts.destroy');

    Route::get('accounting-settings', [AccountingSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('accounting-settings', [AccountingSettingsController::class, 'update'])->name('settings.update');
    Route::post('reconciliation/backfill', [ReportController::class, 'backfill'])->name('reconciliation.backfill');
});

Route::middleware('can:akuntansi.jurnal')->group(function () {
    Route::get('journals/create', [JournalController::class, 'create'])->name('journals.create');
    Route::post('journals', [JournalController::class, 'store'])->name('journals.store');
    Route::post('journals/{journal}/reverse', [JournalController::class, 'reverse'])->whereNumber('journal')->name('journals.reverse');
});

Route::middleware('can:akuntansi.lihat')->group(function () {
    Route::get('journals', [JournalController::class, 'index'])->name('journals.index');
    Route::get('journals/{journal}', [JournalController::class, 'show'])->whereNumber('journal')->name('journals.show');

    Route::get('general-ledger', [ReportController::class, 'ledger'])->name('general-ledger.index');
    Route::get('trial-balance', [ReportController::class, 'trialBalance'])->name('trial-balance.index');
    Route::get('income-statement', [ReportController::class, 'incomeStatement'])->name('income-statement.index');
    Route::get('balance-sheet', [ReportController::class, 'balanceSheet'])->name('balance-sheet.index');
    Route::get('reconciliation', [ReportController::class, 'reconciliation'])->name('reconciliation.index');
});

// Voucher pembayaran bank. Izin per aksi diperiksa di controller lewat FinanceVoucher::can*By (pemisahan tugas).
Route::middleware('can:voucher.buat')->group(function () {
    Route::get('finance-vouchers/create', [FinanceVoucherController::class, 'create'])->name('finance-vouchers.create');
    Route::post('finance-vouchers', [FinanceVoucherController::class, 'store'])->name('finance-vouchers.store');
    Route::get('finance-vouchers/{voucher}/edit', [FinanceVoucherController::class, 'edit'])->whereNumber('voucher')->name('finance-vouchers.edit');
    Route::put('finance-vouchers/{voucher}', [FinanceVoucherController::class, 'update'])->whereNumber('voucher')->name('finance-vouchers.update');
    Route::post('finance-vouchers/{voucher}/submit', [FinanceVoucherController::class, 'submit'])->whereNumber('voucher')->name('finance-vouchers.submit');
});

Route::middleware('can:voucher.periksa')->group(function () {
    Route::post('finance-vouchers/{voucher}/approve', [FinanceVoucherController::class, 'approve'])->whereNumber('voucher')->name('finance-vouchers.approve');
    Route::post('finance-vouchers/{voucher}/reject', [FinanceVoucherController::class, 'reject'])->whereNumber('voucher')->name('finance-vouchers.reject');
});

Route::post('finance-vouchers/{voucher}/sign', [FinanceVoucherController::class, 'sign'])->middleware('can:voucher.tandatangan')->whereNumber('voucher')->name('finance-vouchers.sign');

Route::middleware('can_any:voucher.buat,voucher.periksa,voucher.tandatangan,voucher.lihat-semua')->group(function () {
    Route::get('finance-vouchers', [FinanceVoucherController::class, 'index'])->name('finance-vouchers.index');
    Route::get('finance-vouchers/{voucher}', [FinanceVoucherController::class, 'show'])->whereNumber('voucher')->name('finance-vouchers.show');
    Route::get('finance-vouchers/{voucher}/qr/{collection}', [FinanceVoucherController::class, 'qr'])->whereNumber('voucher')->name('finance-vouchers.qr');
});
