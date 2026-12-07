<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pertanggungjawaban perjalanan dinas setelah pulang: biaya sebenarnya per hari, bukti (struk, tiket), dan selisih terhadap uang muka.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_trips', function (Blueprint $table) {
            $table->string('settlement_status', 12)->nullable()->index();   // draft | submitted | approved
            $table->decimal('actual_days_total', 14, 2)->default(0);
            $table->decimal('actual_hotel', 14, 2)->default(0);
            $table->decimal('actual_meal', 14, 2)->default(0);
            $table->decimal('actual_total', 14, 2)->default(0);
            $table->decimal('settlement_balance', 14, 2)->default(0);        // uang muka - biaya sebenarnya: positif = disetor kembali, negatif = kurang bayar
            $table->text('settlement_note')->nullable();
            $table->timestamp('settlement_submitted_at')->nullable();
            $table->foreignId('settlement_reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('settlement_reviewed_at')->nullable();
            $table->text('settlement_review_note')->nullable();
            $table->foreignId('settlement_voucher_id')->nullable()->constrained('finance_vouchers')->nullOnDelete();
        });

        Schema::table('business_trip_days', function (Blueprint $table) {
            foreach (['transit', 'local', 'rental', 'fuel', 'toll', 'other'] as $kind) {
                $table->decimal("act_$kind", 12, 2)->default(0);
            }
            $table->string('act_other_label', 60)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_trip_days', function (Blueprint $table) {
            $table->dropColumn(['act_transit', 'act_local', 'act_rental', 'act_fuel', 'act_toll', 'act_other', 'act_other_label']);
        });
        Schema::table('business_trips', function (Blueprint $table) {
            $table->dropConstrainedForeignId('settlement_voucher_id');
            $table->dropConstrainedForeignId('settlement_reviewed_by');
            $table->dropColumn(['settlement_status', 'actual_days_total', 'actual_hotel', 'actual_meal', 'actual_total', 'settlement_balance', 'settlement_note', 'settlement_submitted_at', 'settlement_reviewed_at', 'settlement_review_note']);
        });
    }
};
