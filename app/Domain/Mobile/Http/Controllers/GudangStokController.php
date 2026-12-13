<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockSerial;
use App\Support\Biz;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Cek stok di ponsel: cari barang (nama, SKU, model, merek, nomor seri) dan lihat stok per gudang. Harga pokok hanya untuk pemegang harga-beli.lihat. */
class GudangStokController extends GudangBase
{
    private const LIMIT = 30;

    private const SERIAL_LIMIT = 100;

    private const MOVEMENTS = 15;

    public function index(Request $request): Response
    {
        $q = Str::limit(trim((string) $request->query('q', '')), 80, '');
        $mode = $q === '' ? 'minimum' : 'cari';

        $query = $mode === 'minimum' ? GudangFeed::lowStock() : Item::query()->where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->where(function ($w) use ($q) {
            $like = '%'.addcslashes($q, '%_\\').'%';
            $w->where('name', 'like', $like)->orWhere('sku', 'like', $like)->orWhere('model', 'like', $like)
                ->orWhereHas('brand', fn ($b) => $b->where('name', 'like', $like))
                ->orWhereHas('serials', fn ($s) => $s->where('serial_no', 'like', $like));
        });
        $found = $query->with('brand')->orderBy('name')->limit(self::LIMIT + 1)->get();
        $items = $found->take(self::LIMIT);

        $perWarehouse = $this->perWarehouse($items->map(fn (Item $i) => $i->id)->all());
        $hits = $mode === 'cari' ? $this->serialHits($items, $q) : collect();

        return Inertia::render('admin/m/gudang/stok/index', [
            'q' => $q,
            'mode' => $mode,
            'items' => $items->map(function (Item $i) use ($perWarehouse, $hits) {
                $stock = $perWarehouse[$i->id] ?? [];
                $total = array_sum(array_column($stock, 'qty'));
                $hit = $hits[$i->id] ?? null;

                return [
                    'id' => $i->id, 'sku' => $i->sku, 'name' => $i->name, 'description' => collect([$i->brand?->name, $i->model])->filter()->implode(' '),
                    'unit' => $i->unit, 'tracking' => $i->tracking, 'total' => $total, 'min_stock' => $i->min_stock > 0 ? $i->min_stock : null, 'low' => $i->min_stock > 0 && $total < $i->min_stock,
                    'warehouses' => $stock,
                    'serial' => $hit ? ['serial_no' => $hit->serial_no, 'status' => StockSerial::STATUSES[$hit->status] ?? $hit->status, 'warehouse' => $hit->warehouse?->name] : null,
                    'url' => route('admin.mobile.gudang.stok.show', $i->id).($hit ? '?serial='.rawurlencode($hit->serial_no) : ''),
                ];
            })->values()->all(),
            'more' => $found->count() > self::LIMIT,
            'limit' => self::LIMIT,
            'urls' => ['index' => route('admin.mobile.gudang.stok.index'), 'home' => route('admin.mobile.gudang.index')],
        ]);
    }

    public function show(Request $request, int $item): Response
    {
        $user = $this->user($request);
        $item = Item::with('brand')->whereNotIn('kind', Item::NON_STOCK)->findOrFail($item);
        $stock = $this->perWarehouse([$item->id])[$item->id] ?? [];
        $total = array_sum(array_column($stock, 'qty'));
        $focus = trim((string) $request->query('serial', ''));

        $onHand = $item->tracking === 'batch' ? $item->movements()->whereNotNull('batch_id')->selectRaw('batch_id, SUM(qty) as qty')->groupBy('batch_id')->pluck('qty', 'batch_id') : collect();
        $inStock = $item->tracking === 'serial' ? $item->serials()->where('status', 'in_stock')->with('warehouse')->orderBy('serial_no')->limit(self::SERIAL_LIMIT + 1)->get() : collect();
        $focused = $focus !== '' && $item->tracking === 'serial' ? $item->serials()->where('serial_no', $focus)->with(['warehouse', 'customer'])->first() : null;

        return Inertia::render('admin/m/gudang/stok/show', [
            'item' => [
                'id' => $item->id, 'sku' => $item->sku, 'name' => $item->name, 'description' => collect([$item->brand?->name, $item->model])->filter()->implode(' '),
                'unit' => $item->unit, 'tracking' => $item->tracking, 'tracking_label' => Item::TRACKING[$item->tracking] ?? $item->tracking, 'kind' => Item::KINDS[$item->kind] ?? $item->kind,
                'total' => $total, 'min_stock' => $item->min_stock > 0 ? $item->min_stock : null, 'low' => $item->min_stock > 0 && $total < $item->min_stock,
            ],
            'warehouses' => $stock,
            // Harga pokok mengikuti izin desktop; tanpa izin, angkanya tidak dikirim sama sekali.
            'cost' => $user->can('harga-beli.lihat') ? ['avg' => (float) $item->avg_cost, 'value' => round($total * (float) $item->avg_cost, 2)] : null,
            'batches' => $item->tracking === 'batch' ? $item->batches()->orderBy('expiry_date')->get()->map(fn (StockBatch $b) => [
                'id' => $b->id, 'batch_no' => $b->batch_no, 'expiry_date' => $b->expiry_date?->toDateString(), 'on_hand' => (float) ($onHand[$b->id] ?? 0),
                'expired' => (bool) $b->expiry_date?->lt(Biz::today()), 'expiring' => (bool) $b->expiry_date?->lt(Biz::today()->addDays(90)),
            ])->filter(fn (array $b) => $b['on_hand'] > 0)->values()->all() : null,
            'serials' => $item->tracking === 'serial' ? [
                'items' => $inStock->take(self::SERIAL_LIMIT)->map(fn (StockSerial $s) => ['id' => $s->id, 'serial_no' => $s->serial_no, 'warehouse' => $s->warehouse?->name])->values()->all(),
                'more' => $inStock->count() > self::SERIAL_LIMIT,
                'focus' => $focused ? [
                    'serial_no' => $focused->serial_no, 'status' => $focused->status, 'status_label' => StockSerial::STATUSES[$focused->status] ?? $focused->status, 'warehouse' => $focused->warehouse?->name,
                    'customer' => $focused->customer?->name, 'delivered_on' => $focused->delivered_on?->toDateString(), 'warranty_until' => $focused->warranty_until?->toDateString(),
                ] : null,
            ] : null,
            'movements' => $item->movements()->with(['warehouse', 'batch', 'serial', 'user', 'source'])->latest('id')->limit(self::MOVEMENTS)->get()->map(fn (StockMovement $m) => [
                'id' => $m->id, 'moved_at' => $m->moved_at->toDateTimeString(), 'type' => $m->type, 'type_label' => StockMovement::TYPES[$m->type] ?? $m->type, 'qty' => $m->qty,
                'warehouse' => $m->warehouse->name, 'document' => $m->source?->getAttribute('number'), 'batch' => $m->batch?->batch_no, 'serial' => $m->serial?->serial_no, 'user' => $m->user?->name,
            ])->all(),
            'urls' => ['index' => route('admin.mobile.gudang.stok.index'), 'desktop' => route('admin.inventory.items.edit', $item)],
        ]);
    }

    /**
     * Stok per gudang tiap barang (hanya gudang yang berisi atau pernah berisi dan tidak nol), diurutkan menurut nama gudang.
     *
     * @param  array<int, int>  $itemIds
     * @return array<int, list<array{name: string, qty: float}>>
     */
    private function perWarehouse(array $itemIds): array
    {
        if ($itemIds === []) {
            return [];
        }

        $rows = StockMovement::query()->whereIn('item_id', $itemIds)->join('warehouses', 'warehouses.id', '=', 'stock_movements.warehouse_id')
            ->groupBy('stock_movements.item_id', 'warehouses.id', 'warehouses.name')->havingRaw('SUM(stock_movements.qty) <> 0')->orderBy('warehouses.name')
            ->selectRaw('stock_movements.item_id as item_id, warehouses.name as name, SUM(stock_movements.qty) as qty')->get();

        $out = [];
        foreach ($rows as $r) {
            $out[(int) $r->getAttribute('item_id')][] = ['name' => (string) $r->getAttribute('name'), 'qty' => (float) $r->getAttribute('qty')];
        }

        return $out;
    }

    /**
     * Nomor seri yang cocok dengan pencarian, satu per barang (yang persis sama didahulukan).
     *
     * @param  Collection<int, Item>  $items
     * @return Collection<int, StockSerial>
     */
    private function serialHits(Collection $items, string $q): Collection
    {
        if ($items->isEmpty()) {
            return collect();
        }

        return StockSerial::query()->whereIn('item_id', $items->pluck('id'))->where('serial_no', 'like', '%'.addcslashes($q, '%_\\').'%')->with('warehouse')
            ->orderByRaw('serial_no = ? desc', [$q])->orderBy('serial_no')->get()->unique('item_id')->keyBy('item_id');
    }
}
