<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Pengajuan perjalanan dinas (menggantikan formulir Excel 001/HR/Form/2025): rincian per hari, uang muka, dan persetujuan atasan dua tahap.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('business_trips', function (Blueprint $table) {
            $table->id();
            $table->string('number', 40)->nullable()->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->date('requested_on');
            $table->date('depart_on');
            $table->date('return_on');
            $table->string('origin_city', 80);
            $table->json('divisions')->nullable();           // product | sales | service | other
            $table->string('division_other', 80)->nullable();
            $table->json('types')->nullable();               // kode jenis perjalanan 1-9 (lihat BusinessTrip::TYPES)
            $table->string('type_other', 120)->nullable();
            $table->foreignId('sales_order_id')->nullable()->constrained()->nullOnDelete();
            $table->string('so_number', 60)->nullable();
            $table->json('transport')->nullable();           // plane | train | travel | private
            $table->string('ticket_destination', 120)->nullable();
            $table->date('go_date')->nullable();
            $table->string('go_time', 5)->nullable();
            $table->date('back_date')->nullable();
            $table->string('back_time', 5)->nullable();
            $table->unsignedSmallInteger('baggage_kg')->nullable();
            $table->unsignedSmallInteger('hotel_nights')->default(0);
            $table->decimal('hotel_rate', 12, 2)->default(0);
            $table->boolean('hotel_by_office')->default(false);
            $table->string('hotel_note')->nullable();
            $table->unsignedSmallInteger('meal_days')->default(0);
            $table->decimal('meal_rate', 12, 2)->default(0);
            $table->decimal('days_total', 14, 2)->default(0);   // jumlah biaya per hari (transportasi dan lain-lain)
            $table->decimal('hotel_total', 14, 2)->default(0);
            $table->decimal('meal_total', 14, 2)->default(0);
            $table->decimal('total_advance', 14, 2)->default(0);
            $table->string('pay_method', 10)->default('transfer');   // cash | transfer
            $table->string('bank_name', 80)->nullable();
            $table->string('account_name', 120)->nullable();
            $table->text('account_no')->nullable();                  // terenkripsi (cast), tidak masuk log audit
            $table->text('notes')->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->foreignId('approver1_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approver2_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('step1_at')->nullable();
            $table->text('step1_note')->nullable();
            $table->timestamp('step2_at')->nullable();
            $table->text('step2_note')->nullable();
            $table->foreignId('rejected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('rejected_at')->nullable();
            $table->text('reject_note')->nullable();
            $table->foreignId('finance_voucher_id')->nullable()->constrained('finance_vouchers')->nullOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'depart_on']);
            $table->index('approver1_id');
            $table->index('approver2_id');
        });

        Schema::create('business_trip_days', function (Blueprint $table) {
            $table->id();
            $table->foreignId('business_trip_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position')->default(0);
            $table->date('date');
            $table->string('city', 80);
            $table->string('customer', 160)->nullable();
            $table->string('device', 160)->nullable();
            $table->string('purpose')->nullable();
            $table->decimal('cost_transit', 12, 2)->default(0);  // bus / travel / kereta
            $table->decimal('cost_local', 12, 2)->default(0);    // ojek / taksi / taksi online
            $table->decimal('cost_rental', 12, 2)->default(0);   // sewa sepeda motor / mobil
            $table->decimal('cost_fuel', 12, 2)->default(0);     // BBM
            $table->decimal('cost_toll', 12, 2)->default(0);     // parkir / tol
            $table->decimal('cost_other', 12, 2)->default(0);
            $table->string('other_label', 60)->nullable();       // mis. materai
            $table->timestamps();

            $table->index(['business_trip_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('business_trip_days');
        Schema::dropIfExists('business_trips');
    }
};
