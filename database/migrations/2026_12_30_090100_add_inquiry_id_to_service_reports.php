<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Laporan servis yang dibuat dari permintaan servis di situs menyimpan rujukannya.
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('service_reports', function (Blueprint $table) {
            $table->foreignId('inquiry_id')->nullable()->after('customer_id')->constrained('inquiries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('service_reports', function (Blueprint $table) {
            $table->dropConstrainedForeignId('inquiry_id');
        });
    }
};
