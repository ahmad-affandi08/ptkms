<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');                              // tanggal menurut zona lokasi kerja
            $table->timestamp('clock_in_at')->nullable();      // disimpan UTC
            $table->decimal('in_latitude', 10, 7)->nullable();
            $table->decimal('in_longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('in_accuracy_m')->nullable();
            $table->unsignedInteger('in_distance_m')->nullable();
            $table->timestamp('clock_out_at')->nullable();
            $table->decimal('out_latitude', 10, 7)->nullable();
            $table->decimal('out_longitude', 10, 7)->nullable();
            $table->unsignedSmallInteger('out_accuracy_m')->nullable();
            $table->unsignedInteger('out_distance_m')->nullable();
            $table->string('timezone', 32)->default('Asia/Jakarta');
            // Jadwal yang berlaku saat itu, disalin supaya perubahan jadwal nanti tidak mengubah riwayat.
            $table->time('scheduled_start')->nullable();
            $table->time('scheduled_end')->nullable();
            $table->unsignedSmallInteger('break_minutes')->default(0);
            $table->unsignedSmallInteger('tolerance_minutes')->default(0);
            $table->unsignedSmallInteger('late_minutes')->default(0);
            $table->unsignedSmallInteger('early_leave_minutes')->default(0);
            $table->unsignedSmallInteger('work_minutes')->default(0);
            $table->string('mode', 12)->default('office');     // office | field (dinas luar)
            $table->string('source', 12)->default('self');     // self | correction | manual
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'date']);
            $table->index('date');
        });

        Schema::create('attendance_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('clock_in')->nullable();              // jam lokal pada tanggal itu
            $table->time('clock_out')->nullable();
            $table->string('reason');
            $table->string('status', 12)->default('pending');  // pending | approved | rejected | cancelled
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->string('decision_note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_corrections');
        Schema::dropIfExists('attendances');
    }
};
