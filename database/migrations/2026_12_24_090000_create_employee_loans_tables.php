<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pinjaman karyawan: diajukan, disetujui, dicairkan lewat voucher (piutang karyawan), lalu cicilannya dipotong otomatis dari slip gaji.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unsignedTinyInteger('installments');
            $table->decimal('monthly', 14, 2);                            // cicilan biasa; cicilan terakhir = sisa
            $table->string('reason', 255);
            $table->string('status', 12)->default('pending')->index();    // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note', 500)->nullable();
            $table->unsignedSmallInteger('start_year')->nullable();       // periode gaji pertama yang dipotong
            $table->unsignedTinyInteger('start_month')->nullable();
            $table->foreignId('finance_voucher_id')->nullable()->constrained('finance_vouchers')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('loan_repayments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->decimal('amount', 14, 2);
            $table->timestamps();
            $table->unique(['employee_loan_id', 'payroll_run_id']);
        });

        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->foreignId('employee_loan_id')->nullable()->after('employee_id')->constrained()->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payroll_adjustments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_loan_id');
        });
        Schema::dropIfExists('loan_repayments');
        Schema::dropIfExists('employee_loans');
    }
};
