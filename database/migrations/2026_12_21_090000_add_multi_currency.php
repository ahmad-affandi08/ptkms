<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Mata uang asing. Mata uang dasar tetap rupiah (IDR): jurnal dan semua laporan buku besar dalam rupiah. Dokumen (penawaran, pesanan, faktur, pesanan
 * pembelian, tagihan pemasok) menyimpan angkanya dalam mata uang dokumen beserta kurs saat dokumen dibuat; pembayaran menyimpan kurs pembayarannya
 * sehingga selisih kurs terealisasi bisa dijurnalkan. Revaluasi saldo terbuka akhir bulan dicatat di `fx_revaluations`.
 */
return new class extends Migration
{
    /** Tabel dokumen yang angkanya dalam mata uang dokumen. */
    private const DOCUMENTS = ['quotations', 'sales_orders', 'invoices', 'purchase_orders', 'supplier_bills', 'sales_returns', 'purchase_returns', 'supplier_payments'];

    public function up(): void
    {
        Schema::create('currencies', function (Blueprint $table) {
            $table->string('code', 3)->primary();
            $table->string('name', 60);
            $table->string('symbol', 8);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('exchange_rates', function (Blueprint $table) {
            $table->id();
            $table->string('currency_code', 3);
            $table->date('rate_date');
            $table->decimal('rate', 18, 6);                                // rupiah per 1 satuan mata uang
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['currency_code', 'rate_date']);
            $table->foreign('currency_code')->references('code')->on('currencies')->cascadeOnDelete();
        });

        foreach (self::DOCUMENTS as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('currency', 3)->default('IDR');
                $t->decimal('exchange_rate', 18, 6)->default(1);
                $t->index('currency');
            });
        }

        Schema::table('invoice_payments', fn (Blueprint $t) => $t->decimal('exchange_rate', 18, 6)->default(1));
        Schema::table('sales_return_credit_uses', fn (Blueprint $t) => $t->decimal('exchange_rate', 18, 6)->default(1));
        Schema::table('purchase_return_credit_uses', fn (Blueprint $t) => $t->decimal('exchange_rate', 18, 6)->default(1));

        Schema::create('fx_revaluations', function (Blueprint $table) {
            $table->id();
            $table->date('as_of')->unique();                               // tanggal revaluasi (akhir bulan)
            $table->decimal('receivable_adjustment', 15, 2)->default(0);   // + naik, − turun
            $table->decimal('payable_adjustment', 15, 2)->default(0);
            $table->foreignId('journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('reversal_journal_id')->nullable()->constrained('journals')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        $now = now();
        foreach ([['IDR', 'Rupiah Indonesia', 'Rp'], ['USD', 'Dolar Amerika Serikat', 'US$'], ['EUR', 'Euro', '€'], ['SGD', 'Dolar Singapura', 'S$'], ['JPY', 'Yen Jepang', '¥'], ['CNY', 'Yuan Tiongkok', 'CN¥'], ['GBP', 'Poundsterling', '£'], ['AUD', 'Dolar Australia', 'A$']] as [$code, $name, $symbol]) {
            DB::table('currencies')->insert(['code' => $code, 'name' => $name, 'symbol' => $symbol, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
        }

        // Akun selisih kurs ditambahkan ke bagan akun yang sudah ada (bagan baru memasangnya sendiri); dilewati bila kodenya sudah dipakai.
        if (DB::table('accounts')->exists()) {
            foreach ([['4910', 'Laba Selisih Kurs Terealisasi', 'revenue'], ['4920', 'Laba Selisih Kurs Belum Terealisasi', 'revenue'], ['6910', 'Rugi Selisih Kurs Terealisasi', 'expense'], ['6920', 'Rugi Selisih Kurs Belum Terealisasi', 'expense']] as [$code, $name, $type]) {
                DB::table('accounts')->where('code', $code)->exists() || DB::table('accounts')->insert(['code' => $code, 'name' => $name, 'type' => $type, 'is_bank' => false, 'is_active' => true, 'created_at' => $now, 'updated_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fx_revaluations');
        Schema::table('purchase_return_credit_uses', fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
        Schema::table('sales_return_credit_uses', fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
        Schema::table('invoice_payments', fn (Blueprint $t) => $t->dropColumn('exchange_rate'));
        foreach (self::DOCUMENTS as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->dropIndex(['currency']);
                $t->dropColumn(['currency', 'exchange_rate']);
            });
        }
        Schema::dropIfExists('exchange_rates');
        Schema::dropIfExists('currencies');
    }
};
