<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Rumah sakit mitra per provinsi (peta mitra di dasbor). Tidak sama dengan tabel `partners` (brand & klien situs publik).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('partner_locations', function (Blueprint $table) {
            $table->id();
            $table->string('province_code', 10)->index();
            $table->string('province_name', 120);
            $table->string('hospital_name', 150);
            $table->string('address');
            $table->unsignedInteger('maintenance_count')->default(0);
            $table->timestamps();

            $table->unique(['province_code', 'hospital_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('partner_locations');
    }
};
