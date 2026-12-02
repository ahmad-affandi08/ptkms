<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 16)->nullable();
            $table->timestamps();
        });

        Schema::create('work_locations', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('address')->nullable();
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);
            $table->unsignedSmallInteger('radius_m')->default(100);
            // WIB / WITA / WIT: tanggal dan jam kerja dihitung menurut zona lokasi.
            $table->string('timezone', 32)->default('Asia/Jakarta');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('work_schedules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->json('work_days'); // ISO: 1 = Senin ... 7 = Minggu
            $table->time('start_time');
            $table->time('end_time');
            $table->unsignedSmallInteger('break_minutes')->default(60);
            $table->unsignedSmallInteger('late_tolerance_minutes')->default(0);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('holidays', function (Blueprint $table) {
            $table->id();
            $table->date('date')->unique();
            $table->string('name');
            $table->string('type', 16)->default('national'); // national | collective | company
            $table->timestamps();
        });

        Schema::create('leave_types', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('code', 24)->unique();
            $table->boolean('is_paid')->default(true);
            $table->boolean('uses_balance')->default(false);      // cuti tahunan: memotong saldo
            $table->decimal('max_days', 5, 1)->nullable();         // batas per pengajuan (hak per peristiwa)
            $table->boolean('counts_calendar_days')->default(false); // melahirkan/keguguran: hari kalender
            $table->unsignedSmallInteger('attachment_after_days')->nullable(); // wajib lampiran bila lebih dari N hari
            $table->string('gender', 1)->nullable();               // L / P bila khusus
            $table->string('basis')->nullable();                   // dasar aturan, tampil di form
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        foreach (['leave_types', 'holidays', 'work_schedules', 'work_locations', 'departments'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
