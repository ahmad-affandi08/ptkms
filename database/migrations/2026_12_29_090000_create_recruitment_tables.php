<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rekrutmen (lowongan dan kandidat per tahap) dan daftar onboarding karyawan baru.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_openings', function (Blueprint $table) {
            $table->id();
            $table->string('title', 150);
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->unsignedTinyInteger('headcount')->default(1);
            $table->text('description')->nullable();
            $table->string('status', 8)->default('open')->index();        // open | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('candidates', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_opening_id')->constrained()->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('phone', 32)->nullable();
            $table->string('email', 150)->nullable();
            $table->string('source', 80)->nullable();                     // asal: LinkedIn, referensi, dll.
            $table->decimal('expected_salary', 14, 2)->nullable();
            $table->text('notes')->nullable();
            $table->string('stage', 12)->default('applied')->index();     // applied | screening | interview | offer | hired | rejected
            $table->timestamp('stage_changed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('employee_id')->nullable()->constrained()->nullOnDelete();   // terisi saat diterima
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('onboarding_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('title', 200);
            $table->unsignedTinyInteger('sort')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->foreignId('done_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('onboarding_tasks');
        Schema::dropIfExists('candidates');
        Schema::dropIfExists('job_openings');
    }
};
