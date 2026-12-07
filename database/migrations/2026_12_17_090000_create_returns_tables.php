<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function money(Blueprint $table): void
    {
        foreach (['subtotal', 'discount_total', 'tax_total', 'total'] as $column) {
            $table->decimal($column, 15, 2)->default(0);
        }
    }

    public function up(): void
    {
        Schema::create('sales_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('invoice_id')->constrained();
            $table->foreignId('customer_id')->constrained();
            $table->date('return_date');
            $table->string('reason');
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();   // gudang tujuan barang yang kembali
            $this->money($table);
            $table->decimal('applied_total', 15, 2)->default(0);   // dipakai mengurangi sisa tagihan faktur
            $table->decimal('deposit_total', 15, 2)->default(0);   // kelebihan: menjadi saldo kredit pelanggan (utang ke pelanggan)
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('invoice_id');
        });

        Schema::create('sales_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('invoice_line_id')->constrained();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('qty', 12, 2);
            $table->string('unit', 16)->default('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->boolean('restock')->default(false);            // barang masuk kembali ke gudang
            $table->decimal('unit_cost', 15, 2)->default(0);       // harga pokok saat dikirim, untuk membalik HPP
            $table->index('invoice_line_id');
        });

        Schema::table('invoice_payments', function (Blueprint $table) {
            $table->foreignId('sales_return_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
        });

        Schema::create('purchase_returns', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('supplier_bill_id')->constrained();
            $table->foreignId('supplier_id')->constrained();
            $table->date('return_date');
            $table->string('reason');
            $table->foreignId('warehouse_id')->nullable()->constrained()->nullOnDelete();   // gudang asal barang yang dikembalikan
            $this->money($table);
            $table->decimal('applied_total', 15, 2)->default(0);       // mengurangi sisa tagihan
            $table->decimal('receivable_total', 15, 2)->default(0);    // kelebihan: pemasok berutang kepada kita
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('supplier_bill_id');
        });

        Schema::create('purchase_return_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_bill_line_id')->constrained();
            $table->foreignId('item_id')->nullable()->constrained()->nullOnDelete();
            $table->string('description');
            $table->decimal('qty', 12, 2);
            $table->string('unit', 16)->default('unit');
            $table->decimal('unit_price', 15, 2);
            $table->decimal('discount_pct', 5, 2)->default(0);
            $table->decimal('tax_rate', 5, 2)->default(0);
            $table->decimal('line_total', 15, 2)->default(0);
            $table->boolean('restock')->default(false);            // barang keluar dari gudang (dikembalikan ke pemasok)
            $table->decimal('unit_cost', 15, 2)->default(0);       // harga pokok rata-rata saat keluar
            $table->index('supplier_bill_line_id');
        });
    }

    public function down(): void
    {
        Schema::table('invoice_payments', fn (Blueprint $table) => $table->dropConstrainedForeignId('sales_return_id'));
        foreach (['purchase_return_lines', 'purchase_returns', 'sales_return_lines', 'sales_returns'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
