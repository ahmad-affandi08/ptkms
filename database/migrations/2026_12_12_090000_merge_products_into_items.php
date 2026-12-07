<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Satu master untuk barang dan produk: tabel `products` (konten situs) dilebur ke `items`.
 * Barang mendapat kolom tampilan situs; kategori teks bebas diganti kategori terkelola (`product_categories`);
 * foto, riwayat audit, dan pesan masuk dipindahkan ke barang hasil peleburan. Produk yang namanya sama dengan
 * barang yang sudah ada digabung ke barang itu, selain itu dibuatkan barang baru (SKU `WEB-<id>`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('items', function (Blueprint $table) {
            $table->string('slug')->nullable()->unique()->after('sku');
            $table->foreignId('product_category_id')->nullable()->after('category')->constrained()->nullOnDelete();
            $table->json('excerpt')->nullable();
            $table->json('web_description')->nullable();
            $table->json('specs')->nullable();
            $table->json('seo')->nullable();
            $table->string('tokopedia_url')->nullable();
            $table->string('shopee_url')->nullable();
            $table->string('demo_url')->nullable();
            $table->boolean('is_published')->default(false)->index();
            $table->boolean('is_featured')->default(false);
            $table->unsignedInteger('sort')->default(0);
        });

        $this->categories();
        $map = $this->products();

        Schema::table('inquiries', function (Blueprint $table) {
            $table->foreignId('item_id')->nullable()->after('id')->constrained()->nullOnDelete();
        });
        foreach ($map as $productId => $itemId) {
            DB::table('inquiries')->where('product_id', $productId)->update(['item_id' => $itemId]);
        }
        Schema::table('inquiries', fn (Blueprint $table) => $table->dropConstrainedForeignId('product_id'));

        Schema::table('items', fn (Blueprint $table) => $table->dropColumn('category'));
        Schema::drop('products');
    }

    public function down(): void
    {
        // Peleburan tidak dibatalkan: kembalikan dari cadangan basis data bila perlu.
    }

    /** Kategori teks bebas di barang menjadi baris `product_categories` (yang namanya sudah ada dipakai ulang). */
    private function categories(): void
    {
        $known = [];
        foreach (DB::table('product_categories')->get() as $c) {
            foreach ((array) json_decode((string) $c->name, true) as $name) {
                $known[mb_strtolower(trim((string) $name))] = $c->id;
            }
        }

        $texts = DB::table('items')->whereNotNull('category')->where('category', '!=', '')->distinct()->pluck('category');
        foreach ($texts as $text) {
            $key = mb_strtolower(trim((string) $text));
            $known[$key] ??= $this->newCategory(trim((string) $text));
            DB::table('items')->where('category', $text)->update(['product_category_id' => $known[$key]]);
        }
    }

    private function newCategory(string $name): int
    {
        $base = Str::slug($name) ?: 'kategori';
        $slug = $base;
        for ($i = 2; DB::table('product_categories')->where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return DB::table('product_categories')->insertGetId([
            'slug' => $slug, 'name' => json_encode(['id' => $name, 'en' => $name], JSON_UNESCAPED_UNICODE),
            'sort' => (int) DB::table('product_categories')->max('sort') + 1, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /**
     * @return array<int, int> id produk => id barang
     */
    private function products(): array
    {
        $brands = DB::table('partners')->pluck('name', 'id');
        $map = [];
        $taken = [];

        foreach (DB::table('products')->orderBy('id')->get() as $p) {
            $brand = $p->brand_id ? $brands[$p->brand_id] ?? null : null;
            $item = DB::table('items')->whereRaw('lower(name) = ?', [mb_strtolower((string) $p->name)])->whereNotIn('id', $taken)->orderBy('id')->first();

            $web = [
                'slug' => $p->slug, 'excerpt' => $p->excerpt, 'web_description' => $p->description, 'specs' => $p->specs, 'seo' => $p->seo,
                'tokopedia_url' => $p->tokopedia_url, 'shopee_url' => $p->shopee_url, 'demo_url' => $p->demo_url,
                'is_published' => $p->is_published, 'is_featured' => $p->is_featured, 'sort' => $p->sort, 'updated_at' => now(),
            ];

            if ($item) {
                DB::table('items')->where('id', $item->id)->update($web + [
                    'product_category_id' => $p->product_category_id ?? $item->product_category_id,
                    'brand' => $item->brand ?: $brand, 'model' => $item->model ?: $p->model, 'registration_no' => $item->registration_no ?: $p->akl_number,
                ]);
                $id = (int) $item->id;
            } else {
                $sku = "WEB-{$p->id}";
                for ($i = 2; DB::table('items')->where('sku', $sku)->exists(); $i++) {
                    $sku = "WEB-{$p->id}-{$i}";
                }
                $id = (int) DB::table('items')->insertGetId($web + [
                    'sku' => $sku, 'name' => $p->name, 'brand' => $brand, 'model' => $p->model, 'registration_no' => $p->akl_number,
                    'product_category_id' => $p->product_category_id, 'kind' => $p->type === 'software' ? 'software' : 'equipment',
                    'unit' => 'unit', 'tracking' => 'none', 'is_active' => true, 'created_at' => $p->created_at,
                ]);
            }

            $taken[] = $id;
            $map[(int) $p->id] = $id;

            // Ganti jenis dulu supaya produk berikutnya yang idnya kebetulan sama dengan id barang tidak ikut terbawa.
            DB::table('media')->where('model_type', 'product')->where('model_id', $p->id)->update(['model_type' => 'item', 'model_id' => $id]);
            DB::table('activity_log')->where('subject_type', 'product')->where('subject_id', $p->id)->update(['subject_type' => 'item', 'subject_id' => $id]);
        }

        return $map;
    }
};
