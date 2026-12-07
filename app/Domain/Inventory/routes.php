<?php

use App\Domain\Inventory\Http\Controllers\ItemController;
use App\Domain\Inventory\Http\Controllers\StockAdjustmentController;
use App\Domain\Inventory\Http\Controllers\StockMovementController;
use App\Domain\Inventory\Http\Controllers\StockReceiptController;
use App\Domain\Inventory\Http\Controllers\WarehouseController;
use Illuminate\Support\Facades\Route;

// Dimuat oleh InventoryServiceProvider: awalan `admin`, nama `admin.inventory.`, middleware web+auth+admin.

Route::middleware('can:stok.kelola')->group(function () {
    Route::resource('items', ItemController::class)->only(['create', 'store', 'update']);
    Route::resource('warehouses', WarehouseController::class)->only(['index', 'create', 'store', 'edit', 'update']);

    Route::resource('stock-receipts', StockReceiptController::class)->only(['create', 'store', 'edit', 'update', 'destroy']);
    Route::post('stock-receipts/{stock_receipt}/post', [StockReceiptController::class, 'post'])->name('stock-receipts.post');

    Route::resource('stock-adjustments', StockAdjustmentController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update', 'destroy']);
    Route::post('stock-adjustments/{stock_adjustment}/post', [StockAdjustmentController::class, 'post'])->name('stock-adjustments.post');
});

Route::middleware('can_any:stok.lihat,stok.kelola,penjualan.kelola,konten.kelola')->group(function () {
    Route::resource('items', ItemController::class)->only(['index', 'edit']);
});

Route::middleware('can_any:stok.lihat,stok.kelola')->group(function () {
    Route::resource('stock-receipts', StockReceiptController::class)->only(['index', 'show']);
    Route::get('stock-movements', StockMovementController::class)->name('stock-movements.index');
});
