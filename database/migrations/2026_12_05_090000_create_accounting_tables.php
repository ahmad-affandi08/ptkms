<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('accounts', function (Blueprint $table) {
            $table->id();
            $table->string('code', 16)->unique();
            $table->string('name');
            $table->string('type', 10);                   // asset | liability | equity | revenue | cogs | expense
            $table->boolean('is_bank')->default(false);   // akun kas/bank: bisa dipilih sebagai sumber atau tujuan pembayaran
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('journals', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->date('date')->index();
            $table->string('description');
            $table->string('kind', 8)->default('auto');   // auto (dari dokumen) | manual
            $table->string('source_key', 60)->nullable()->unique(); // mencegah dokumen yang sama dijurnalkan dua kali
            $table->string('source_type', 60)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->foreignId('reversal_of_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('journal_id')->constrained()->cascadeOnDelete();
            $table->foreignId('account_id')->constrained();
            $table->decimal('debit', 15, 2)->default(0);
            $table->decimal('credit', 15, 2)->default(0);
            $table->string('memo')->nullable();
            $table->index('account_id');
        });

        Schema::table('invoice_payments', fn (Blueprint $table) => $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete());
        Schema::table('supplier_payments', fn (Blueprint $table) => $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete());
        Schema::table('supplier_bill_lines', fn (Blueprint $table) => $table->foreignId('account_id')->nullable()->constrained('accounts')->nullOnDelete());
    }

    public function down(): void
    {
        foreach (['supplier_bill_lines', 'supplier_payments', 'invoice_payments'] as $name) {
            Schema::table($name, fn (Blueprint $table) => $table->dropConstrainedForeignId('account_id'));
        }
        foreach (['journal_lines', 'journals', 'accounts'] as $name) {
            Schema::dropIfExists($name);
        }
    }
};
