<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bank_reconciliations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('account_id')->constrained('accounts');
            $table->date('statement_date');
            $table->decimal('statement_balance', 15, 2);
            $table->decimal('opening_balance', 15, 2)->default(0);       // saldo rekening koran yang sudah direkonsiliasi sebelumnya
            $table->string('status', 10)->default('draft');              // draft | completed
            $table->timestamp('completed_at')->nullable();
            $table->foreignId('completed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['account_id', 'status']);
        });

        // Satu baris jurnal hanya bisa dicocokkan sekali (unik), jadi tidak ada baris yang ikut dua rekonsiliasi.
        Schema::create('bank_reconciliation_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->foreignId('journal_line_id')->unique()->constrained();
            $table->timestamps();
        });

        Schema::create('bank_statement_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bank_reconciliation_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->string('description')->nullable();
            $table->decimal('amount', 15, 2);                            // + uang masuk, − uang keluar
            $table->foreignId('journal_line_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['bank_statement_lines', 'bank_reconciliation_lines', 'bank_reconciliations'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
