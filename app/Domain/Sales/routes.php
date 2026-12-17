<?php

use App\Domain\Sales\Http\Controllers\CrmActivityController;
use App\Domain\Sales\Http\Controllers\CustomerContactController;
use App\Domain\Sales\Http\Controllers\CustomerController;
use App\Domain\Sales\Http\Controllers\DeliveryOrderController;
use App\Domain\Sales\Http\Controllers\InvoiceController;
use App\Domain\Sales\Http\Controllers\OpportunityController;
use App\Domain\Sales\Http\Controllers\QuotationController;
use App\Domain\Sales\Http\Controllers\ReceivablesAgingController;
use App\Domain\Sales\Http\Controllers\SalesOrderController;
use App\Domain\Sales\Http\Controllers\SalesReturnController;
use App\Domain\Sales\Http\Controllers\SalesSettingsController;
use App\Domain\Sales\SalesServiceProvider as Sales;
use Illuminate\Support\Facades\Route;

$any = fn (array $permissions) => 'can_any:'.implode(',', $permissions);

// Pelanggan: izin menulis (pelanggan.kelola) dan kepemilikan baris dicek di controller.
Route::middleware($any(Sales::CUSTOMER_ACCESS))->group(function () {
    Route::resource('customers', CustomerController::class)->except('destroy');
    Route::post('customers/{customer}/contacts', [CustomerContactController::class, 'store'])->name('customers.contacts.store');
    Route::put('customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'update'])->name('customers.contacts.update');
    Route::delete('customers/{customer}/contacts/{contact}', [CustomerContactController::class, 'destroy'])->name('customers.contacts.destroy');
    Route::post('customers/{customer}/activities', [CustomerContactController::class, 'activity'])->name('customers.activities.store');
});

Route::middleware($any(Sales::CRM_ACCESS))->group(function () {
    Route::resource('opportunities', OpportunityController::class)->except('destroy');
    Route::post('opportunities/{opportunity}/stage', [OpportunityController::class, 'stage'])->name('opportunities.stage');
    Route::resource('crm-activities', CrmActivityController::class)->only(['index', 'create', 'store'])->parameters(['crm-activities' => 'activity']);
    Route::post('crm-activities/{activity}/done', [CrmActivityController::class, 'done'])->name('crm-activities.done');
});

Route::middleware($any(Sales::QUOTATION_ACCESS))->group(function () {
    Route::resource('quotations', QuotationController::class)->except('destroy');
    foreach (['submit' => 'submit', 'approve' => 'approve', 'send-back' => 'sendBack', 'sent' => 'sent', 'accept' => 'accept', 'decline' => 'decline', 'duplicate' => 'duplicate', 'cancel' => 'cancel'] as $uri => $method) {
        Route::post("quotations/{quotation}/$uri", [QuotationController::class, $method])->name("quotations.$uri");
    }
});

Route::middleware($any(Sales::ORDER_ACCESS))->group(function () {
    Route::resource('sales-orders', SalesOrderController::class)->only(['index', 'create', 'store', 'show', 'update'])->parameters(['sales-orders' => 'order']);
    Route::post('sales-orders/{order}/cancel', [SalesOrderController::class, 'cancel'])->name('sales-orders.cancel');
});

Route::middleware($any(Sales::DELIVERY_ACCESS))->group(function () {
    Route::resource('delivery-orders', DeliveryOrderController::class)->parameters(['delivery-orders' => 'delivery']);
    Route::post('delivery-orders/{delivery}/ship', [DeliveryOrderController::class, 'ship'])->name('delivery-orders.ship');
    Route::post('delivery-orders/{delivery}/invoice', [DeliveryOrderController::class, 'invoice'])->name('delivery-orders.invoice');
});

Route::middleware($any(Sales::INVOICE_ACCESS))->group(function () {
    Route::resource('invoices', InvoiceController::class)->only(['index', 'show', 'update']);
    Route::post('invoices/{invoice}/tax-number', [InvoiceController::class, 'takeTaxNumber'])->name('invoices.tax-number');
    Route::post('invoices/{invoice}/void', [InvoiceController::class, 'void'])->name('invoices.void');
    Route::post('invoices/{invoice}/payments', [InvoiceController::class, 'pay'])->name('invoices.payments.store');
    Route::post('invoices/{invoice}/use-credit', [InvoiceController::class, 'useCredit'])->name('invoices.use-credit');
});

Route::middleware('can:faktur.kelola')->group(function () {
    Route::get('sales-returns/create', [SalesReturnController::class, 'create'])->name('sales-returns.create');
    Route::post('sales-returns', [SalesReturnController::class, 'store'])->name('sales-returns.store');
    Route::post('sales-returns/{sales_return}/void', [SalesReturnController::class, 'void'])->whereNumber('sales_return')->name('sales-returns.void');
    Route::post('sales-returns/{sales_return}/refund', [SalesReturnController::class, 'refund'])->whereNumber('sales_return')->name('sales-returns.refund');
});
Route::middleware($any(Sales::INVOICE_ACCESS))->group(function () {
    Route::get('sales-returns', [SalesReturnController::class, 'index'])->name('sales-returns.index');
    Route::get('sales-returns/{sales_return}', [SalesReturnController::class, 'show'])->whereNumber('sales_return')->name('sales-returns.show');
});

Route::get('receivables-aging', ReceivablesAgingController::class)->middleware($any(Sales::RECEIVABLES_ACCESS))->name('receivables-aging.index');
Route::middleware('can:penjualan.pengaturan')->group(function () {
    Route::get('sales-settings', [SalesSettingsController::class, 'edit'])->name('settings.edit');
    Route::put('sales-settings', [SalesSettingsController::class, 'update'])->name('settings.update');
});
