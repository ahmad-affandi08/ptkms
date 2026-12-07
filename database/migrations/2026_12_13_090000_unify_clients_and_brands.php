<?php

use App\Domain\Sales\Models\Customer;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Klien situs menjadi bagian Pelanggan, dan merek barang menjadi pilihan dari master Merek (`partners` bertipe brand).
 * - customers: tanda "tampil di website sebagai klien" beserta link dan urutan; logonya di media koleksi `images`.
 * - Klien lama di `partners` dipindah ke pelanggan (yang namanya sama dipakai ulang), lalu barisnya dihapus.
 * - items.brand (teks bebas) diganti items.brand_id; merek yang belum ada dibuat tersembunyi (tidak langsung tampil di situs).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('show_on_site')->default(false)->index();
            $table->string('site_url')->nullable();
            $table->unsignedInteger('site_sort')->default(0);
        });
        Schema::table('items', function (Blueprint $table) {
            $table->foreignId('brand_id')->nullable()->after('slug')->constrained('partners')->nullOnDelete();
        });

        $this->clients();
        $this->brands();

        Schema::table('items', fn (Blueprint $table) => $table->dropColumn('brand'));
    }

    public function down(): void
    {
        // Penyatuan tidak dibatalkan: kembalikan dari cadangan basis data bila perlu.
    }

    private function clients(): void
    {
        foreach (DB::table('partners')->where('type', 'client')->orderBy('sort')->orderBy('id')->get() as $p) {
            $key = Customer::key((string) $p->name);
            $customer = $key === '' ? null : DB::table('customers')->where('name_key', $key)->orderBy('id')->first();
            $site = ['show_on_site' => (bool) $p->is_published, 'site_url' => $p->url, 'site_sort' => $p->sort, 'updated_at' => now()];

            if ($customer) {
                DB::table('customers')->where('id', $customer->id)->update($site);
                $id = (int) $customer->id;
            } else {
                $next = (int) DB::table('customers')->max('id') + 1;
                $code = 'CUST-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT);
                for ($i = 2; DB::table('customers')->where('code', $code)->exists(); $i++) {
                    $code = 'CUST-'.str_pad((string) $next, 4, '0', STR_PAD_LEFT)."-{$i}";
                }
                $id = (int) DB::table('customers')->insertGetId($site + [
                    'code' => $code, 'name' => $p->name, 'name_key' => $key, 'type' => 'other', 'status' => 'active', 'created_at' => $p->created_at,
                ]);
            }

            DB::table('media')->where('model_type', 'partner')->where('model_id', $p->id)->update(['model_type' => 'customer', 'model_id' => $id]);
            DB::table('partners')->where('id', $p->id)->delete();
        }
    }

    private function brands(): void
    {
        $ids = [];
        foreach (DB::table('partners')->where('type', 'brand')->orderBy('id')->get() as $p) {
            $ids[mb_strtolower(trim((string) $p->name))] ??= $p->id;
        }

        $names = DB::table('items')->whereNotNull('brand')->where('brand', '!=', '')->distinct()->pluck('brand');
        foreach ($names as $name) {
            $key = mb_strtolower(trim((string) $name));
            $ids[$key] ??= DB::table('partners')->insertGetId([
                'type' => 'brand', 'name' => trim((string) $name), 'sort' => (int) DB::table('partners')->max('sort') + 1,
                'is_published' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('items')->where('brand', $name)->update(['brand_id' => $ids[$key]]);
        }
    }
};
