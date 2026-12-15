<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

// Cicilan pinjaman yang ditunda untuk satu periode gaji: periode itu tidak dipotong, sisa pinjaman tetap sama (cicilan mundur sebulan).
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('loan_skips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['employee_loan_id', 'year', 'month']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loan_skips');
    }
};
