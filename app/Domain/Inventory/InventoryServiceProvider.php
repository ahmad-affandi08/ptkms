<?php

namespace App\Domain\Inventory;

use App\Admin\DomainProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Support\Dashboard;
use App\Domain\Sales\Support\SalesSettings;
use App\Models\User;
use App\Support\Biz;

/** Domain Stok: barang, gudang, penerimaan barang, penyesuaian stok, dan buku besar stok. */
class InventoryServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'inventory';
    }

    public function nav(): array
    {
        $group = 'Stok & Pengiriman';

        return [
            ['group' => $group, 'label' => 'Barang & Stok', 'route' => 'admin.inventory.items.index', 'icon' => 'cube', 'can' => ['stok.lihat', 'stok.kelola', 'penjualan.kelola', 'konten.kelola'], 'sort' => 1],
            ['group' => $group, 'label' => 'Kategori Barang', 'route' => 'admin.site.product-categories.index', 'icon' => 'tag', 'can' => ['konten.kelola', 'stok.kelola'], 'sort' => 4],
            ['group' => $group, 'label' => 'Penerimaan Barang', 'route' => 'admin.inventory.stock-receipts.index', 'icon' => 'download', 'can' => ['stok.kelola', 'stok.lihat'], 'sort' => 2],
            ['group' => $group, 'label' => 'Penyesuaian Stok (Opname)', 'route' => 'admin.inventory.stock-adjustments.index', 'icon' => 'adjustments-horizontal', 'can' => ['stok.kelola'], 'sort' => 3],
            ['group' => $group, 'label' => 'Pergerakan Stok', 'route' => 'admin.inventory.stock-movements.index', 'icon' => 'list-details', 'can' => ['stok.lihat', 'stok.kelola'], 'sort' => 5],
            ['group' => $group, 'label' => 'Gudang', 'route' => 'admin.inventory.warehouses.index', 'icon' => 'warehouse', 'can' => ['stok.kelola'], 'sort' => 6],
        ];
    }

    public function search(User $user, string $term): array
    {
        return $user->canAny(['stok.lihat', 'stok.kelola', 'penjualan.kelola', 'konten.kelola'])
            ? $this->hits('Barang', 'cube', Item::query(), ['sku', 'name', 'brand.name', 'model'], $term, fn (Item $i) => [
                'label' => $i->name, 'description' => $i->sku, 'url' => route('admin.inventory.items.edit', $i),
            ])
            : [];
    }

    public function stats(User $user): array
    {
        if (! $user->canAny(['stok.lihat', 'stok.kelola'])) {
            return [];
        }

        $days = (int) SalesSettings::get('expiry_alert_days');
        $low = Item::where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->where('min_stock', '>', 0)
            ->whereRaw('COALESCE((select sum(qty) from stock_movements where stock_movements.item_id = items.id), 0) < items.min_stock')->orderBy('name')->pluck('name');
        // Stok per batch dihitung dalam satu query (dulu satu query per batch).
        $batches = StockBatch::with('item')->whereNotNull('expiry_date')->where('expiry_date', '<=', Biz::today()->addDays($days)->toDateString())
            ->withSum('movements as on_hand', 'qty')->get()->filter(fn (StockBatch $b) => (float) $b->getAttribute('on_hand') > 0);
        $licences = Item::where('is_active', true)->whereNotNull('registration_expires')->whereDate('registration_expires', '<=', Biz::today()->addDays($days))->pluck('name');

        return ['Stok' => [
            ['label' => 'Stok di bawah minimum', 'value' => $low->count(), 'description' => $low->take(3)->implode(', ') ?: 'Semua aman', 'color' => $low->isNotEmpty() ? 'danger' : 'success', 'url' => route('admin.inventory.items.index', ['filters' => ['low' => '1']])],
            ['label' => "Batch kedaluwarsa ≤ $days hari", 'value' => $batches->count(), 'description' => $batches->take(2)->map(fn (StockBatch $b) => "{$b->item->name} ({$b->batch_no})")->implode(', ') ?: 'Tidak ada', 'color' => $batches->isNotEmpty() ? 'warning' : 'gray'],
            ['label' => "Izin edar berakhir ≤ $days hari", 'value' => $licences->count(), 'description' => $licences->take(3)->implode(', ') ?: 'Tidak ada', 'color' => $licences->isNotEmpty() ? 'warning' : 'gray'],
        ]];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
