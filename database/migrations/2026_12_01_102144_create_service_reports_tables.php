<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Kolom `details` menampung isian form yang tidak dicari/difilter (daftar alat, sparepart, jam perjalanan, dst).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('service_reports', function (Blueprint $table) {
            $table->id();
            $table->string('dispatch_no', 32)->unique();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('technician_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('customer_name', 120);
            $table->string('customer_address')->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->string('device_name', 100);
            $table->string('serial_number', 100)->nullable();
            $table->string('device_location', 120)->nullable();
            $table->text('complaint');
            $table->text('action_taken')->nullable();
            $table->string('status', 16)->default('open');
            $table->timestamp('opened_at');
            $table->timestamp('completed_at')->nullable();
            $table->json('details')->nullable();
            $table->timestamps();

            $table->index(['status', 'opened_at']);
            $table->index(['technician_id', 'opened_at']);
        });

        Schema::create('service_report_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_report_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('from_status', 16)->nullable();
            $table->string('to_status', 16);
            $table->text('note')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_report_logs');
        Schema::dropIfExists('service_reports');
    }
};
