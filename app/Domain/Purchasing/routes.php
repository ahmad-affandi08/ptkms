<?php

use App\Domain\Purchasing\Http\Controllers\PayablesAgingController;
use App\Domain\Purchasing\Http\Controllers\PurchaseOrderController;
use App\Domain\Purchasing\Http\Controllers\PurchaseReturnController;
use App\Domain\Purchasing\Http\Controllers\PurchaseSettingsController;
use App\Domain\Purchasing\Http\Controllers\SupplierBillController;
use App\Domain\Purchasing\Http\Controllers\SupplierController;
use App\Domain\Purchasing\Http\Controllers\SupplierPaymentController;
use Illuminate\Support\Facades\Route;

// Dimuat oleh PurchasingServiceProvider: awalan `admin`, nama `admin.purchasing.`, middleware web+auth+admin.
// Rute `create` didaftarkan sebelum `{model}` supaya tidak tertelan parameter.

Route::get('suppliers', [SupplierController::class, 'index'])->name('suppliers.index')->middleware('can_any:pembelian.lihat,pemasok.kelola,pembelian.kelola,hutang.kelola');
Route::middleware('can:pemasok.kelola')->group(function () {
    Route::resource('suppliers', SupplierController::class)->only(['create', 'store', 'edit', 'update']);
});

Route::middleware('can:pembelian.kelola')->group(function () {
    Route::resource('purchase-orders', PurchaseOrderController::class)->only(['create', 'store', 'edit', 'update']);
    Route::post('purchase-orders/{purchase_order}/submit', [PurchaseOrderController::class, 'submit'])->name('purchase-orders.submit');
    Route::post('purchase-orders/{purchase_order}/receive', [PurchaseOrderController::class, 'receive'])->name('purchase-orders.receive');
    Route::post('purchase-orders/{purchase_order}/close', [PurchaseOrderController::class, 'close'])->name('purchase-orders.close');
    Route::post('purchase-orders/{purchase_order}/cancel', [PurchaseOrderController::class, 'cancel'])->name('purchase-orders.cancel');
});
Route::middleware('can:pembelian.setujui')->group(function () {
    Route::post('purchase-orders/{purchase_order}/approve', [PurchaseOrderController::class, 'approve'])->name('purchase-orders.approve');
    Route::post('purchase-orders/{purchase_order}/send-back', [PurchaseOrderController::class, 'sendBack'])->name('purchase-orders.send-back');
});
Route::post('purchase-orders/{purchase_order}/bill', [PurchaseOrderController::class, 'bill'])->name('purchase-orders.bill')->middleware('can:hutang.kelola');
Route::resource('purchase-orders', PurchaseOrderController::class)->only(['index', 'show'])->middleware('can_any:pembelian.lihat,pembelian.kelola,pembelian.setujui');

Route::middleware('can:hutang.kelola')->group(function () {
    Route::resource('supplier-bills', SupplierBillController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::post('supplier-bills/{supplier_bill}/post', [SupplierBillController::class, 'post'])->name('supplier-bills.post');
    Route::put('supplier-bills/{supplier_bill}/tax-number', [SupplierBillController::class, 'taxNumber'])->name('supplier-bills.tax-number');
    Route::post('supplier-bills/{supplier_bill}/void', [SupplierBillController::class, 'void'])->name('supplier-bills.void');
});
Route::post('supplier-bills/{supplier_bill}/release', [SupplierBillController::class, 'release'])->name('supplier-bills.release')->middleware('can:hutang.setujui');
Route::resource('supplier-bills', SupplierBillController::class)->only(['index', 'show'])->middleware('can_any:pembelian.lihat,hutang.kelola,hutang.setujui');

Route::middleware('can:hutang.kelola')->group(function () {
    Route::get('purchase-returns/create', [PurchaseReturnController::class, 'create'])->name('purchase-returns.create');
    Route::post('purchase-returns', [PurchaseReturnController::class, 'store'])->name('purchase-returns.store');
    Route::post('purchase-returns/{purchase_return}/void', [PurchaseReturnController::class, 'void'])->whereNumber('purchase_return')->name('purchase-returns.void');
    Route::post('purchase-returns/{purchase_return}/refund', [PurchaseReturnController::class, 'refund'])->whereNumber('purchase_return')->name('purchase-returns.refund');
    Route::post('supplier-bills/{supplier_bill}/use-credit', [SupplierBillController::class, 'useCredit'])->name('supplier-bills.use-credit');
});
Route::middleware('can_any:pembelian.lihat,hutang.kelola,hutang.setujui')->group(function () {
    Route::get('purchase-returns', [PurchaseReturnController::class, 'index'])->name('purchase-returns.index');
    Route::get('purchase-returns/{purchase_return}', [PurchaseReturnController::class, 'show'])->whereNumber('purchase_return')->name('purchase-returns.show');
});

Route::resource('supplier-payments', SupplierPaymentController::class)->only(['create', 'store'])->middleware('can:hutang.kelola');
Route::post('supplier-payments/{supplier_payment}/approve', [SupplierPaymentController::class, 'approve'])->name('supplier-payments.approve')->middleware('can:hutang.setujui');
Route::post('supplier-payments/{supplier_payment}/cancel', [SupplierPaymentController::class, 'cancel'])->name('supplier-payments.cancel')->middleware('can_any:hutang.kelola,hutang.setujui');
Route::resource('supplier-payments', SupplierPaymentController::class)->only(['index', 'show'])->middleware('can_any:pembelian.lihat,hutang.kelola,hutang.setujui');

Route::get('payables-aging', PayablesAgingController::class)->name('payables-aging')->middleware('can_any:hutang.kelola,hutang.setujui,pembelian.lihat');

Route::middleware('can:pembelian.pengaturan')->group(function () {
    Route::get('purchase-settings', [PurchaseSettingsController::class, 'edit'])->name('settings');
    Route::put('purchase-settings', [PurchaseSettingsController::class, 'update'])->name('settings.update');
});
