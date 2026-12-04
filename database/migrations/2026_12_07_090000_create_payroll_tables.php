<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Penggajian (Fase 5): komponen gaji, gaji per karyawan, periode gaji, slip, dan penyesuaian. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payroll_components', function (Blueprint $table) {
            $table->id();
            $table->string('code', 24)->unique();
            $table->string('name', 100);
            $table->boolean('in_wage')->default(true);   // upah tetap: dasar iuran BPJS, lembur, THR, dan potongan alfa
            $table->boolean('taxable')->default(true);   // penghasilan bruto untuk PPh 21
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('sort')->default(100);
            $table->timestamps();
        });

        Schema::create('employee_compensations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->unique()->constrained()->cascadeOnDelete();
            $table->decimal('base_salary', 14, 2)->default(0);
            $table->string('tax_status', 5)->default('TK/0');        // PTKP pada awal tahun: TK/0..3, K/0..3
            $table->string('tax_borne_by', 8)->default('employee');  // employee (dipotong dari gaji) | company (tunjangan pajak, gross up)
            $table->boolean('bpjs_kes')->default(true);
            $table->boolean('bpjs_jht')->default(true);
            $table->boolean('bpjs_jp')->default(true);
            $table->boolean('bpjs_jkk')->default(true);
            $table->boolean('bpjs_jkm')->default(true);
            $table->decimal('jkk_rate', 5, 2)->nullable();           // tarif JKK khusus; kosong = tarif umum di aturan penggajian
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('employee_compensation_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('compensation_id')->constrained('employee_compensations')->cascadeOnDelete();
            $table->foreignId('component_id')->constrained('payroll_components')->restrictOnDelete();
            $table->decimal('amount', 14, 2);
            $table->unique(['compensation_id', 'component_id']);
        });

        Schema::create('payroll_runs', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('month');
            $table->string('title', 120);
            $table->string('status', 12)->default('draft');          // draft | calculated | approved | paid
            $table->date('pay_date')->nullable();
            $table->date('thr_reference')->nullable();                // tanggal acuan masa kerja THR (hari raya), bila THR diisi
            $table->unsignedInteger('employee_count')->default(0);
            $table->decimal('total_gross', 16, 2)->default(0);        // penghasilan tunai sebelum potongan
            $table->decimal('total_employer_bpjs', 16, 2)->default(0);
            $table->decimal('total_pph21', 16, 2)->default(0);
            $table->decimal('total_net', 16, 2)->default(0);
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('paid_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('calculated_at')->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->unique(['year', 'month']);
        });

        Schema::create('payslips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            // Salinan data saat dihitung, supaya slip lama tidak berubah bila data karyawan diubah.
            $table->string('employee_no', 32)->nullable();
            $table->string('employee_name', 150);
            $table->string('department', 120)->nullable();
            $table->string('job_title', 255)->nullable();
            $table->string('tax_status', 5);
            $table->string('tax_borne_by', 8)->default('employee');
            $table->boolean('tax_id_missing')->default(false);        // tanpa NPWP/NIK: PPh 21 lebih tinggi 20%
            $table->date('join_date')->nullable();
            $table->decimal('prorate', 6, 4)->default(1);              // bagian bulan bekerja (masuk/berhenti di tengah bulan)
            $table->unsignedTinyInteger('workdays')->default(0);
            $table->unsignedTinyInteger('absent_days')->default(0);
            foreach (['base_salary', 'fixed_allowance', 'other_allowance', 'overtime', 'bonus', 'thr', 'gross_cash',
                'jkk', 'jkm', 'kes_employer', 'jht_employer', 'jp_employer', 'kes_employee', 'jht_employee', 'jp_employee',
                'tax_allowance', 'taxable_gross', 'pph21', 'deductions_other', 'net_pay'] as $column) {
                $table->decimal($column, 14, 2)->default(0);
            }
            $table->string('pph21_method', 8)->default('ter');         // ter | final
            $table->json('details')->nullable();                       // rincian perhitungan untuk ditelusuri
            $table->timestamps();
            $table->unique(['payroll_run_id', 'employee_id']);
            $table->index('employee_id');
        });

        Schema::create('payslip_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payslip_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                                // earning | deduction | employer | tax
            $table->string('code', 24);
            $table->string('label', 150);
            $table->decimal('amount', 14, 2);
            $table->unsignedSmallInteger('sort')->default(0);
        });

        // Saldo awal tahun berjalan: penghasilan dan PPh 21 bulan-bulan sebelum penggajian dipindah ke sistem ini (untuk hitung ulang Desember).
        Schema::create('payroll_openings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('year');
            $table->unsignedTinyInteger('months')->default(0);          // jumlah bulan yang sudah dipotong di luar sistem
            $table->decimal('gross', 16, 2)->default(0);                // penghasilan bruto kumulatif
            $table->decimal('deductions', 16, 2)->default(0);           // iuran JHT/JP pegawai (+ zakat) kumulatif
            $table->decimal('pph21', 16, 2)->default(0);                // PPh 21 yang sudah dipotong
            $table->timestamps();
            $table->unique(['employee_id', 'year']);
        });

        Schema::create('payroll_adjustments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('payroll_run_id')->constrained()->cascadeOnDelete();
            $table->foreignId('employee_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                                // earning | deduction
            $table->string('type', 12)->default('other');              // bonus | thr | kasbon | potongan | other
            $table->string('label', 150);
            $table->decimal('amount', 14, 2);
            $table->boolean('taxable')->default(true);                 // hanya untuk earning
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['payroll_run_id', 'employee_id']);
        });
    }

    public function down(): void
    {
        foreach (['payroll_adjustments', 'payroll_openings', 'payslip_lines', 'payslips', 'payroll_runs', 'employee_compensation_items', 'employee_compensations', 'payroll_components'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
