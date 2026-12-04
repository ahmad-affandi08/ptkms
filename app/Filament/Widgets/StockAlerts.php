<?php

namespace App\Filament\Widgets;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Sales\Support\SalesSettings;
use App\Filament\Resources\ItemResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Collection;

class StockAlerts extends StatsOverviewWidget
{
    // Tanpa lazy: lihat FinanceStats.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Stok';

    public static function canView(): bool
    {
        return auth()->user()?->canAny(['stok.lihat', 'stok.kelola']) ?? false;
    }

    /** @return Collection<int, string> barang di bawah stok minimum */
    private function low(): Collection
    {
        return Item::where('is_active', true)->where('kind', '!=', 'service')->where('min_stock', '>', 0)
            ->whereRaw('COALESCE((select sum(qty) from stock_movements where stock_movements.item_id = items.id), 0) < items.min_stock')->orderBy('name')->pluck('name');
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $days = (int) SalesSettings::get('expiry_alert_days');
        $low = $this->low();
        $batches = StockBatch::with('item')->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', today()->addDays($days))->get()
            ->filter(fn (StockBatch $b) => $b->item->onHand(null, $b->id) > 0);
        $licences = Item::where('is_active', true)->whereNotNull('registration_expires')->whereDate('registration_expires', '<=', today()->addDays($days))->pluck('name');

        return [
            Stat::make('Stok di bawah minimum', $low->count())->description($low->take(3)->implode(', ') ?: 'Semua aman')->color($low->isNotEmpty() ? 'danger' : 'success')->url(ItemResource::getUrl()),
            Stat::make("Batch kedaluwarsa ≤ $days hari", $batches->count())->description($batches->take(2)->map(fn (StockBatch $b) => "{$b->item->name} ({$b->batch_no})")->implode(', ') ?: 'Tidak ada')->color($batches->isNotEmpty() ? 'warning' : 'gray'),
            Stat::make("Izin edar berakhir ≤ $days hari", $licences->count())->description($licences->take(3)->implode(', ') ?: 'Tidak ada')->color($licences->isNotEmpty() ? 'warning' : 'gray'),
        ];
    }
}
