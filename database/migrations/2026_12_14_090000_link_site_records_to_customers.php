<?php

use App\Domain\Sales\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Laporan servis, peta mitra RS, proyek, dan testimoni menaut ke Pelanggan. Tautan lama diisi otomatis bila
 * namanya cocok dengan tepat satu pelanggan (sama seperti pengecekan nama ganda di CRM); sisanya dibiarkan kosong.
 */
return new class extends Migration
{
    /** Tabel => kolom nama teks bebas yang dicocokkan. */
    private const TABLES = ['service_reports' => 'customer_name', 'partner_locations' => 'hospital_name', 'projects' => 'client', 'testimonials' => 'institution'];

    public function up(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->foreignId('customer_id')->nullable()->constrained()->nullOnDelete());
        }

        $unique = DB::table('customers')->select('name_key', DB::raw('min(id) as id'))->groupBy('name_key')->havingRaw('count(*) = 1')->pluck('id', 'name_key');

        foreach (self::TABLES as $table => $column) {
            DB::table($table)->whereNotNull($column)->select(['id', $column])->orderBy('id')->chunkById(200, function ($rows) use ($table, $column, $unique) {
                foreach ($rows as $row) {
                    $key = Customer::key((string) $row->{$column});
                    $key !== '' && isset($unique[$key]) && DB::table($table)->where('id', $row->id)->update(['customer_id' => $unique[$key]]);
                }
            });
        }
    }

    public function down(): void
    {
        // Penautan tidak dibatalkan: kolom customer_id dibiarkan.
    }
};
