<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Retur: pembatalan (status), saldo kredit yang bisa dipakai atau dikembalikan (credit_remaining + tabel pemakaian), dan barang
 * bernomor seri/batch (nomor seri dan batch tercatat di baris retur).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['sales_returns' => 'deposit_total', 'purchase_returns' => 'receivable_total'] as $table => $balance) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('status', 8)->default('posted')->after('number');   // posted | void
                $t->string('void_reason')->nullable();
                $t->timestamp('voided_at')->nullable();
                $t->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
                $t->decimal('credit_remaining', 15, 2)->default(0);            // saldo kredit yang belum dipakai atau dikembalikan
            });
            DB::table($table)->update(['credit_remaining' => DB::raw($balance)]);
        }

        foreach (['sales_return_lines', 'purchase_return_lines'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->json('serials')->nullable();                                // [{no, delivered_on, warranty_until}] barang bernomor seri
                $t->foreignId('batch_id')->nullable()->constrained('stock_batches')->nullOnDelete();
            });
        }

        Schema::create('sales_return_credit_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_return_id')->constrained();
            $table->string('kind', 8);                                          // invoice (dipakai ke faktur) | refund (dikembalikan ke pelanggan)
            $table->foreignId('invoice_id')->nullable()->constrained();
            $table->foreignId('invoice_payment_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('accounts');
            $table->decimal('amount', 15, 2);
            $table->date('used_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('sales_return_id');
        });

        Schema::create('purchase_return_credit_uses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_return_id')->constrained();
            $table->string('kind', 8);                                          // bill (dipakai ke tagihan) | refund (diterima dari pemasok)
            $table->foreignId('supplier_bill_id')->nullable()->constrained();
            $table->foreignId('account_id')->nullable()->constrained('accounts');
            $table->decimal('amount', 15, 2);
            $table->date('used_on');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index('purchase_return_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_return_credit_uses');
        Schema::dropIfExists('sales_return_credit_uses');
        foreach (['purchase_return_lines', 'sales_return_lines'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('batch_id');
                $t->dropColumn('serials');
            });
        }
        foreach (['purchase_returns', 'sales_returns'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropConstrainedForeignId('voided_by');
                $t->dropColumn(['status', 'void_reason', 'voided_at', 'credit_remaining']);
            });
        }
    }
};
