<?php

use App\Domain\Accounting\Http\Controllers\AccountController;
use App\Domain\Accounting\Http\Controllers\AccountingSettingsController;
use App\Domain\Accounting\Http\Controllers\BankReconciliationController;
use App\Domain\Accounting\Http\Controllers\BudgetController;
use App\Domain\Accounting\Http\Controllers\BudgetReportController;
use App\Domain\Accounting\Http\Controllers\CurrencyController;
use App\Domain\Accounting\Http\Controllers\FinanceVoucherController;
use App\Domain\Accounting\Http\Controllers\FixedAssetController;
use App\Domain\Accounting\Http\Controllers\FxRevaluationController;
use App\Domain\Accounting\Http\Controllers\JournalController;
use App\Domain\Accounting\Http\Controllers\ReportController;
use App\Domain\Accounting\Http\Controllers\VatReportController;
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

Route::middleware('can:kurs.kelola')->group(function () {
    Route::post('currencies', [CurrencyController::class, 'store'])->name('currencies.store');
    Route::put('currencies/{currency}', [CurrencyController::class, 'update'])->name('currencies.update');
    Route::post('currencies/{currency}/rates', [CurrencyController::class, 'storeRate'])->name('currencies.rates.store');
    Route::delete('exchange-rates/{exchange_rate}', [CurrencyController::class, 'destroyRate'])->whereNumber('exchange_rate')->name('exchange-rates.destroy');
    Route::post('fx-revaluation', [FxRevaluationController::class, 'run'])->name('fx-revaluation.run');
    Route::post('fx-revaluation/{fx_revaluation}/undo', [FxRevaluationController::class, 'undo'])->whereNumber('fx_revaluation')->name('fx-revaluation.undo');
});

Route::middleware('can:anggaran.kelola')->group(function () {
    Route::post('budgets', [BudgetController::class, 'store'])->name('budgets.store');
    Route::put('budgets/{budget}', [BudgetController::class, 'update'])->whereNumber('budget')->name('budgets.update');
    Route::delete('budgets/{budget}', [BudgetController::class, 'destroy'])->whereNumber('budget')->name('budgets.destroy');
});

Route::middleware('can:akuntansi.jurnal')->group(function () {
    Route::post('bank-reconciliations', [BankReconciliationController::class, 'store'])->name('bank-reconciliations.store');
    Route::post('bank-reconciliations/{bank_reconciliation}/toggle', [BankReconciliationController::class, 'toggle'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.toggle');
    Route::post('bank-reconciliations/{bank_reconciliation}/import', [BankReconciliationController::class, 'import'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.import');
    Route::post('bank-reconciliations/{bank_reconciliation}/match', [BankReconciliationController::class, 'match'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.match');
    Route::post('bank-reconciliations/{bank_reconciliation}/complete', [BankReconciliationController::class, 'complete'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.complete');
    Route::delete('bank-reconciliations/{bank_reconciliation}', [BankReconciliationController::class, 'destroy'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.destroy');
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
    Route::get('bank-reconciliations', [BankReconciliationController::class, 'index'])->name('bank-reconciliations.index');
    Route::get('bank-reconciliations/{bank_reconciliation}', [BankReconciliationController::class, 'show'])->whereNumber('bank_reconciliation')->name('bank-reconciliations.show');
    Route::get('currencies', [CurrencyController::class, 'index'])->name('currencies.index');
    Route::get('currencies/{currency}', [CurrencyController::class, 'show'])->name('currencies.show');
    Route::get('fx-revaluation', [FxRevaluationController::class, 'index'])->name('fx-revaluation.index');
    Route::get('budgets', [BudgetController::class, 'index'])->name('budgets.index');
    Route::get('budgets/{budget}', [BudgetController::class, 'show'])->whereNumber('budget')->name('budgets.show');
    Route::get('budget-report', [BudgetReportController::class, 'index'])->name('budget-report.index');
    Route::get('budget-report/export', [BudgetReportController::class, 'export'])->name('budget-report.export');
    Route::get('vat', [VatReportController::class, 'index'])->name('vat.index');
    Route::get('vat/export', [VatReportController::class, 'export'])->name('vat.export');
});

// Aset tetap: melihat butuh akuntansi.lihat atau aset.kelola; mengubah, menyusutkan, dan melepas butuh aset.kelola.
Route::middleware('can:aset.kelola')->group(function () {
    Route::get('fixed-assets/create', [FixedAssetController::class, 'create'])->name('fixed-assets.create');
    Route::post('fixed-assets', [FixedAssetController::class, 'store'])->name('fixed-assets.store');
    Route::post('fixed-assets/depreciation', [FixedAssetController::class, 'run'])->name('fixed-assets.depreciation.run');
    Route::post('fixed-assets/depreciation/{journal}/undo', [FixedAssetController::class, 'undo'])->whereNumber('journal')->name('fixed-assets.depreciation.undo');
    Route::get('fixed-assets/{fixed_asset}/edit', [FixedAssetController::class, 'edit'])->whereNumber('fixed_asset')->name('fixed-assets.edit');
    Route::put('fixed-assets/{fixed_asset}', [FixedAssetController::class, 'update'])->whereNumber('fixed_asset')->name('fixed-assets.update');
    Route::delete('fixed-assets/{fixed_asset}', [FixedAssetController::class, 'destroy'])->whereNumber('fixed_asset')->name('fixed-assets.destroy');
    Route::post('fixed-assets/{fixed_asset}/dispose', [FixedAssetController::class, 'dispose'])->whereNumber('fixed_asset')->name('fixed-assets.dispose');
});

Route::middleware('can_any:akuntansi.lihat,aset.kelola')->group(function () {
    Route::get('fixed-assets', [FixedAssetController::class, 'index'])->name('fixed-assets.index');
    Route::get('fixed-assets/depreciation', [FixedAssetController::class, 'depreciation'])->name('fixed-assets.depreciation');
    Route::get('fixed-assets/{fixed_asset}', [FixedAssetController::class, 'show'])->whereNumber('fixed_asset')->name('fixed-assets.show');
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
