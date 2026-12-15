<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Penilaian kinerja: SDM membuka siklus, atasan menilai tiap bawahan dengan kriteria tetap (1-5), karyawan membaca hasilnya.
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('review_cycles', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->date('period_start');
            $table->date('period_end');
            $table->string('status', 10)->default('open')->index();       // open | closed
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('performance_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('review_cycle_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->foreignId('reviewer_id')->nullable()->constrained('users')->nullOnDelete();   // kosong = karyawan tanpa atasan: diisi pemegang kinerja.kelola
            $table->string('status', 14)->default('pending')->index();    // pending | submitted | acknowledged
            $table->json('scores')->nullable();                           // {kunci kriteria: 1..5}
            $table->decimal('average', 3, 2)->nullable();
            $table->text('strengths')->nullable();
            $table->text('improvements')->nullable();
            $table->timestamp('submitted_at')->nullable();
            $table->timestamp('acknowledged_at')->nullable();
            $table->text('reply')->nullable();                            // tanggapan karyawan
            $table->timestamps();
            $table->unique(['review_cycle_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('performance_reviews');
        Schema::dropIfExists('review_cycles');
    }
};
