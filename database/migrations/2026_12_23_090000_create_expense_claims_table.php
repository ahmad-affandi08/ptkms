<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Klaim biaya karyawan di luar perjalanan dinas (bensin, parkir, bahan kecil, dan sebagainya): bukti foto, persetujuan atasan, lalu voucher pembayaran Keuangan.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_claims', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('spent_on');
            $table->string('category', 20);
            $table->decimal('amount', 14, 2);
            $table->string('description', 255);
            $table->string('status', 12)->default('pending')->index();   // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->foreignId('finance_voucher_id')->nullable()->constrained('finance_vouchers')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_claims');
    }
};
