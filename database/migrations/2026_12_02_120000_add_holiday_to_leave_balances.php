<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_balances', function (Blueprint $table) {
            // Pemotongan cuti karena cuti bersama: satu kali per karyawan per hari libur.
            $table->foreignId('holiday_id')->nullable()->after('leave_request_id')->constrained()->nullOnDelete();
            $table->unique(['employee_id', 'holiday_id']);
        });
    }

    public function down(): void
    {
        Schema::table('leave_balances', function (Blueprint $table) {
            $table->dropUnique(['employee_id', 'holiday_id']);
            $table->dropConstrainedForeignId('holiday_id');
        });
    }
};
