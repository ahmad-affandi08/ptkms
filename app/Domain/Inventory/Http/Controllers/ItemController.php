<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Admin\Table;
use App\Domain\FieldService\Models\Partner;
use App\Domain\Inventory\Http\Requests\ItemRequest;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Site\Models\ProductCategory;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

class ItemController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $cost = $user->can('harga-beli.lihat');
        // Seperti panel lama, daftar awalnya hanya barang aktif ("Semua" menampilkan yang nonaktif juga).
        $request->query->set('filters', ['active' => 'yes', ...(array) $request->query('filters', [])]);

        return Inertia::render('admin/inventory/items/index', [
            'table' => Table::make(Item::query()->with('brand')->withSum('movements as stock', 'qty'), $request)
                ->search(['sku', 'name', 'brand.name', 'model'])
                ->sortable(['name', 'sku', 'sell_price'])
                ->defaultSort('name', 'asc')
                ->filter('kind', fn ($q, $v) => $q->where('kind', $v))
                ->filter('low', fn ($q) => $q->whereNotIn('kind', Item::NON_STOCK)->whereRaw('COALESCE((select sum(qty) from stock_movements where stock_movements.item_id = items.id), 0) < items.min_stock'))
                ->filter('active', fn ($q, $v) => $v === 'all' ?: $q->where('is_active', $v === 'yes'))
                ->filter('web', fn ($q, $v) => $q->where('is_published', $v === 'yes'))
                ->map(fn (Item $i) => [
                    'id' => $i->id, 'sku' => $i->sku, 'name' => $i->name, 'description' => collect([$i->brand?->name, $i->model])->filter()->implode(' '),
                    'kind' => $i->kind, 'unit' => $i->unit, 'tracked' => $i->tracksStock(), 'stock' => $i->tracksStock() ? (float) ($i->getAttribute('stock') ?? 0) : null,
                    'min_stock' => $i->min_stock, 'low' => $i->tracksStock() && (float) ($i->getAttribute('stock') ?? 0) < $i->min_stock,
                    'sell_price' => $i->sell_price, 'avg_cost' => $cost ? $i->avg_cost : null, 'is_active' => $i->is_active, 'is_published' => $i->is_published,
                    'url' => route('admin.inventory.items.edit', $i),
                ])->get(),
            'filterOptions' => ['kind' => Item::KINDS, 'low' => ['1' => 'Ya'], 'active' => ['yes' => 'Aktif', 'no' => 'Nonaktif', 'all' => 'Semua'], 'web' => ['yes' => 'Tampil di website', 'no' => 'Tidak tampil']],
            'can_cost' => $cost,
            'urls' => ['create' => $user->can('stok.kelola') ? route('admin.inventory.items.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, new Item(['kind' => 'equipment', 'tracking' => 'none', 'unit' => 'unit', 'sell_price' => 0, 'min_stock' => 0, 'warranty_months' => 0, 'is_active' => true]));
    }

    public function store(ItemRequest $request): RedirectResponse
    {
        $item = Item::create($request->validated());

        return redirect()->route('admin.inventory.items.edit', $item)->with('success', 'Barang ditambahkan.');
    }

    /** Pemegang izin penjualan melihat barang (hanya baca); mengubahnya butuh stok.kelola. */
    public function edit(Request $request, Item $item): Response
    {
        return $this->form($request, $item);
    }

    public function update(ItemRequest $request, Item $item): RedirectResponse
    {
        $data = $request->validated();
        // Pelacakan tidak bisa diubah setelah ada pergerakan stok.
        $item->movements()->exists() && $data['tracking'] = $item->tracking;
        $item->update($data);

        return redirect()->route('admin.inventory.items.edit', $item)->with('success', 'Barang disimpan.');
    }

    private function form(Request $request, Item $item): Response
    {
        $user = $request->user();
        $edit = $item->exists;
        $movements = $edit ? $item->movements()->with(['warehouse', 'batch', 'serial', 'user'])->latest('id')->limit(50)->get() : collect();
        $onHand = $edit && $item->tracking === 'batch' ? $item->movements()->whereNotNull('batch_id')->selectRaw('batch_id, SUM(qty) as qty')->groupBy('batch_id')->pluck('qty', 'batch_id') : collect();

        return Inertia::render('admin/inventory/items/form', [
            'item' => [
                'id' => $item->id, 'sku' => $item->sku ?? '', 'name' => $item->name ?? '', 'kind' => $item->kind, 'brand_id' => (string) ($item->brand_id ?? ''), 'model' => $item->model ?? '',
                'product_category_id' => (string) ($item->product_category_id ?? ''), 'unit' => $item->unit, 'tracking' => $item->tracking, 'sell_price' => (float) $item->sell_price, 'min_stock' => (float) $item->min_stock,
                'warranty_months' => (int) $item->warranty_months, 'registration_no' => $item->registration_no ?? '', 'registration_expires' => $item->registration_expires?->toDateString() ?? '',
                'tax_exempt' => (bool) $item->tax_exempt, 'is_active' => (bool) $item->is_active, 'description' => $item->description ?? '',
                'avg_cost' => $user->can('harga-beli.lihat') ? (float) $item->avg_cost : null,
            ],
            'can_edit' => $user->can('stok.kelola'),
            'tracking_locked' => $edit && $item->movements()->exists(),
            'options' => ['brands' => Partner::query()->where('type', 'brand')->orderBy('name')->pluck('name', 'id')->all(), 'kind' => Item::KINDS, 'tracking' => Item::TRACKING, 'categories' => ProductCategory::query()->orderBy('sort')->get()->mapWithKeys(fn (ProductCategory $c) => [(string) $c->id => (string) $c->tr('name')])->all()],
            'website' => $edit && $user->can('konten.kelola') ? $this->website($item) : null,
            'serials' => $edit && $item->tracking === 'serial' ? $item->serials()->with(['customer', 'warehouse'])->latest('id')->limit(200)->get()->map(fn (StockSerial $s) => [
                'id' => $s->id, 'serial_no' => $s->serial_no, 'status' => $s->status, 'warehouse' => $s->warehouse?->name, 'customer' => $s->customer?->name,
                'delivered_on' => $s->delivered_on?->toDateString(), 'warranty_until' => $s->warranty_until?->toDateString(), 'warranty_expired' => (bool) $s->warranty_until?->lt(Biz::today()),
            ])->all() : null,
            'batches' => $edit && $item->tracking === 'batch' ? $item->batches()->orderBy('expiry_date')->get()->map(fn (StockBatch $b) => [
                'id' => $b->id, 'batch_no' => $b->batch_no, 'expiry_date' => $b->expiry_date?->toDateString(), 'on_hand' => (float) ($onHand[$b->id] ?? 0),
                'expired' => (bool) $b->expiry_date?->lt(Biz::today()), 'expiring' => (bool) $b->expiry_date?->lt(Biz::today()->addDays(90)),
            ])->all() : null,
            'movements' => $movements->map(fn (StockMovement $m) => [
                'id' => $m->id, 'moved_at' => $m->moved_at->toDateTimeString(), 'type' => $m->type, 'qty' => $m->qty, 'warehouse' => $m->warehouse->name,
                'batch' => $m->batch?->batch_no, 'serial' => $m->serial?->serial_no, 'user' => $m->user?->name,
            ])->all(),
            'urls' => ['index' => route('admin.inventory.items.index'), 'website' => $edit ? route('admin.site.items.website', $item) : null, 'categories' => route('admin.site.product-categories.index'), 'save' => $edit ? route('admin.inventory.items.update', $item) : route('admin.inventory.items.store')],
        ]);
    }

    /**
     * Isi bagian "Tampil di website" (katalog publik) untuk form.
     *
     * @return array<string, mixed>
     */
    private function website(Item $item): array
    {
        $loc = fn (mixed $v) => ['id' => (string) (((array) $v)['id'] ?? ''), 'en' => (string) (((array) $v)['en'] ?? '')];
        $seo = $item->seo ?? [];

        return [
            'excerpt' => $loc($item->excerpt), 'web_description' => $loc($item->web_description), 'specs' => $item->specs ?? [],
            'seo' => collect(['id', 'en'])->mapWithKeys(fn ($l) => [$l => ['title' => (string) ($seo[$l]['title'] ?? ''), 'description' => (string) ($seo[$l]['description'] ?? '')]])->all(),
            'is_published' => $item->is_published, 'is_featured' => $item->is_featured, 'sort' => (int) $item->sort,
            'demo_url' => $item->demo_url ?? '', 'tokopedia_url' => $item->tokopedia_url ?? '', 'shopee_url' => $item->shopee_url ?? '',
            'public_url' => $item->slug ? rtrim((string) config('app.url'), '/').'/produk/'.$item->slug : null,
            'images' => $item->getMedia('images')->map(fn (Media $m) => ['id' => $m->id, 'url' => $m->hasGeneratedConversion('thumb') ? $m->getUrl('thumb') : $m->getUrl()])->values()->all(),
        ];
    }
}
