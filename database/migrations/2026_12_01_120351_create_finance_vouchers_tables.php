<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Voucher pembayaran bank dengan alur maker -> checker -> signer. Pengguna yang terlibat tidak boleh terhapus (restrict).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('finance_vouchers', function (Blueprint $table) {
            $table->id();
            $table->string('voucher_no', 64)->unique();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('maker_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('checker_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->foreignId('signer_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('pay_to', 160);
            $table->date('voucher_date');
            $table->decimal('total_amount', 15, 2)->default(0);
            $table->string('amount_in_words')->nullable();
            $table->string('bank_name', 120)->nullable();
            $table->text('note')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('finance_voucher_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_voucher_id')->constrained()->cascadeOnDelete();
            $table->string('acc_no', 32);
            $table->string('account_name', 160);
            $table->string('description')->nullable();
            $table->decimal('amount', 15, 2);
            $table->timestamps();
        });

        Schema::create('finance_voucher_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('finance_voucher_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->string('action', 16);
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('finance_voucher_logs');
        Schema::dropIfExists('finance_voucher_items');
        Schema::dropIfExists('finance_vouchers');
    }
};
