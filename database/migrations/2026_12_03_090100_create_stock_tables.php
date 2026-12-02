<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->string('address')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku', 40)->unique();
            $table->string('name');
            $table->string('brand')->nullable();
            $table->string('model')->nullable();
            $table->string('category')->nullable();
            $table->text('description')->nullable();
            $table->string('unit', 16)->default('unit');
            $table->string('kind', 12)->default('equipment');   // equipment | spare_part | consumable | service
            $table->string('tracking', 8)->default('none');    // none | serial | batch
            $table->decimal('sell_price', 15, 2)->default(0);
            $table->decimal('avg_cost', 15, 2)->default(0);     // harga pokok rata-rata bergerak, diperbarui saat barang masuk
            $table->decimal('min_stock', 12, 2)->default(0);
            $table->boolean('tax_exempt')->default(false);      // bebas PPN (alat kesehatan tertentu)
            $table->string('registration_no')->nullable();      // izin edar alkes (AKL/AKD/PKD)
            $table->date('registration_expires')->nullable();
            $table->unsignedSmallInteger('warranty_months')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('stock_batches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('batch_no', 64);
            $table->date('expiry_date')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'batch_no']);
        });

        Schema::create('stock_serials', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained()->cascadeOnDelete();
            $table->string('serial_no', 80);
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 12)->default('in_stock'); // in_stock | sold | scrapped
            $table->foreignId('customer_id')->nullable()->constrained()->nullOnDelete();
            $table->date('delivered_on')->nullable();
            $table->date('warranty_until')->nullable();
            $table->timestamps();
            $table->unique(['item_id', 'serial_no']);
        });

        // Buku besar stok: stok = jumlah baris. Tidak pernah diubah atau dihapus; koreksi lewat baris baru.
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('warehouse_id')->constrained();
            $table->decimal('qty', 12, 2);                      // + masuk, - keluar
            $table->string('type', 12);                         // receipt | delivery | adjustment | return
            $table->decimal('unit_cost', 15, 2)->nullable();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->foreignId('serial_id')->nullable()->constrained('stock_serials')->nullOnDelete();
            $table->nullableMorphs('source');
            $table->string('note')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('moved_at');
            $table->timestamps();
            $table->index(['item_id', 'warehouse_id']);
        });

        Schema::create('stock_receipts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('received_on');
            $table->string('supplier_name')->nullable();
            $table->string('supplier_doc_no')->nullable();
            $table->string('status', 8)->default('draft');      // draft | posted
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_receipt_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_receipt_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained();
            $table->decimal('qty', 12, 2);
            $table->decimal('unit_cost', 15, 2)->default(0);
            $table->string('batch_no', 64)->nullable();
            $table->date('expiry_date')->nullable();
            $table->json('serials')->nullable();
        });

        Schema::create('stock_adjustments', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('warehouse_id')->constrained();
            $table->date('adjusted_on');
            $table->string('reason');
            $table->string('status', 8)->default('draft');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('stock_adjustment_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_adjustment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('item_id')->constrained();
            $table->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            $table->decimal('qty_diff', 12, 2);                 // + lebih banyak dari catatan, - kurang
        });
    }

    public function down(): void
    {
        foreach (['stock_adjustment_lines', 'stock_adjustments', 'stock_receipt_lines', 'stock_receipts', 'stock_movements', 'stock_serials', 'stock_batches', 'items', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
