<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('employees', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->unique()->constrained()->nullOnDelete();
            $table->string('employee_no', 32)->unique();
            $table->string('full_name');
            $table->string('gender', 1)->nullable();           // L / P
            $table->string('birth_place')->nullable();
            $table->date('birth_date')->nullable();
            $table->string('religion', 24)->nullable();
            $table->string('marital_status', 16)->nullable();  // TK / K / K/I dsb. dipakai untuk PTKP di tahap gaji
            $table->unsignedTinyInteger('dependents')->default(0);
            $table->text('address')->nullable();
            $table->string('phone', 32)->nullable();
            $table->string('personal_email')->nullable();
            $table->foreignId('department_id')->nullable()->constrained()->nullOnDelete();
            $table->string('job_title')->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('employees')->nullOnDelete();
            $table->string('employment_status', 16)->default('pkwtt'); // probation | pkwt | pkwtt | magang | harian
            $table->date('join_date')->nullable();
            $table->date('contract_end_date')->nullable();
            $table->foreignId('work_schedule_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('work_location_id')->nullable()->constrained()->nullOnDelete();
            $table->string('attendance_mode', 12)->default('office'); // office | field | exempt
            // Data sensitif: terenkripsi di database, tampil hanya untuk pemegang izin karyawan.data-sensitif.
            $table->text('nik')->nullable();
            $table->text('npwp')->nullable();
            $table->text('bpjs_kesehatan_no')->nullable();
            $table->text('bpjs_ketenagakerjaan_no')->nullable();
            $table->string('bank_name')->nullable();
            $table->text('bank_account_no')->nullable();
            $table->string('bank_account_name')->nullable();
            $table->string('emergency_name')->nullable();
            $table->string('emergency_relation')->nullable();
            $table->string('emergency_phone', 32)->nullable();
            $table->string('status', 12)->default('active'); // active | resigned | terminated
            $table->date('end_date')->nullable();            // tanggal berhenti
            $table->string('end_reason')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('employee_contracts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('type', 16);                      // probation | pkwt | pkwtt | magang | harian
            $table->string('number')->nullable();
            $table->date('start_date');
            $table->date('end_date')->nullable();           // kosong untuk PKWTT
            $table->string('notes')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employee_contracts');
        Schema::dropIfExists('employees');
    }
};
