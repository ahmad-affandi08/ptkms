<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->date('start_date');
            $table->date('end_date');
            $table->string('half_day', 4)->nullable();         // am | pm, hanya untuk satu hari
            $table->decimal('days', 5, 1);
            $table->text('reason')->nullable();
            $table->string('contact_phone', 32)->nullable();   // yang bisa dihubungi saat cuti
            $table->string('status', 16)->default('pending_manager'); // pending_manager | pending_hr | approved | rejected | cancelled
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('manager_at')->nullable();
            $table->string('manager_note')->nullable();
            $table->foreignId('hr_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('hr_at')->nullable();
            $table->string('hr_note')->nullable();
            $table->timestamps();
            $table->index(['employee_id', 'start_date']);
            $table->index('status');
        });

        // Buku besar saldo: hak (+) dan pemakaian atau koreksi (-). Saldo = hasil hitung, bukan angka yang disimpan.
        Schema::create('leave_balances', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->foreignId('leave_type_id')->constrained();
            $table->string('kind', 12);                        // grant | usage | adjustment
            $table->decimal('days', 5, 1);
            $table->date('effective_date');
            $table->date('expires_on')->nullable();
            $table->unsignedSmallInteger('period')->nullable(); // tahun ke-n masa kerja (hak otomatis)
            $table->foreignId('leave_request_id')->nullable()->constrained()->nullOnDelete();
            $table->string('note')->nullable();
            $table->timestamps();
            $table->unique(['employee_id', 'leave_type_id', 'kind', 'period']);
            $table->index(['employee_id', 'leave_type_id']);
        });

        Schema::create('overtime_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->time('start_time');
            $table->time('end_time');
            $table->decimal('hours', 4, 2);
            $table->string('day_type', 12);                    // workday | rest_day | holiday
            $table->decimal('weighted_hours', 5, 2);           // jam setara upah lembur (Kepmenakertrans 102/2004)
            $table->text('reason');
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
        foreach (['overtime_requests', 'leave_balances', 'leave_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
