<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fixed_assets', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name');
            $table->string('category', 16)->default('equipment');
            $table->string('serial_number', 80)->nullable();
            $table->string('location')->nullable();
            $table->text('notes')->nullable();
            $table->date('acquired_on');
            $table->date('depreciation_start');                              // awal bulan pertama yang disusutkan
            $table->decimal('cost', 15, 2);
            $table->decimal('residual_value', 15, 2)->default(0);
            $table->unsignedSmallInteger('useful_life_months');
            $table->decimal('accumulated_opening', 15, 2)->default(0);        // sudah disusutkan sebelum dicatat di sistem
            $table->decimal('accumulated_depreciation', 15, 2)->default(0);   // opening + semua penyusutan terjurnal
            $table->string('status', 10)->default('active');                  // active | disposed
            $table->date('disposed_on')->nullable();
            $table->decimal('disposal_proceeds', 15, 2)->nullable();
            $table->foreignId('disposal_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('asset_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('accumulated_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->foreignId('expense_account_id')->nullable()->constrained('accounts')->nullOnDelete();
            $table->timestamps();
            $table->index('status');
        });

        Schema::create('fixed_asset_depreciations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('fixed_asset_id')->constrained()->cascadeOnDelete();
            $table->date('period');                                           // tanggal 1 bulan yang disusutkan
            $table->decimal('amount', 15, 2);
            $table->foreignId('journal_id')->constrained('journals');
            $table->timestamps();
            $table->unique(['fixed_asset_id', 'period']);
            $table->index('journal_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fixed_asset_depreciations');
        Schema::dropIfExists('fixed_assets');
    }
};
