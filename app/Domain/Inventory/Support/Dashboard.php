<?php

namespace App\Domain\Inventory\Support;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Sales\Support\SalesSettings;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;

/** Isi dasbor domain Stok (kontrak: docs/ARCHITECTURE.md bagian 4.9); satu query per widget, ambang hari sama dengan stats(). */
final class Dashboard
{
    private const ON_HAND = '(select sum(qty) from stock_movements where stock_movements.item_id = items.id)';

    /** @return array{kpis: list<array<string, mixed>>, tasks: list<array<string, mixed>>}|array{} */
    public static function for(User $user): array
    {
        if (! $user->canAny(['stok.lihat', 'stok.kelola'])) {
            return [];
        }

        $days = (int) SalesSettings::get('expiry_alert_days');
        $url = route('admin.inventory.items.index');
        $tasks = [];

        $low = Item::where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->where('min_stock', '>', 0)->whereRaw('COALESCE('.self::ON_HAND.', 0) < items.min_stock')->orderBy('name')->pluck('name');
        $low->isNotEmpty() && $tasks[] = ['label' => 'Stok di bawah minimum', 'count' => $low->count(), 'url' => route('admin.inventory.items.index', ['filters' => ['low' => '1']]), 'tone' => 'bad', 'detail' => $low->take(3)->implode(', ')];

        $batches = StockBatch::join('items', 'items.id', '=', 'stock_batches.item_id')->whereNotNull('expiry_date')->whereDate('expiry_date', '<=', Biz::today()->addDays($days))
            ->whereRaw('(select sum(qty) from stock_movements where stock_movements.batch_id = stock_batches.id) > 0')->orderBy('expiry_date')->get(['items.name', 'stock_batches.batch_no']);
        $batches->isNotEmpty() && $tasks[] = ['label' => "Batch kedaluwarsa ≤ $days hari", 'count' => $batches->count(), 'url' => $url, 'tone' => 'warn', 'detail' => $batches->take(2)->map(fn ($b) => "{$b->getAttribute('name')} ({$b->batch_no})")->implode(', ')];

        $licences = Item::where('is_active', true)->whereNotNull('registration_expires')->whereDate('registration_expires', '<=', Biz::today()->addDays($days))->orderBy('registration_expires')->pluck('name');
        $licences->isNotEmpty() && $tasks[] = ['label' => "Izin edar berakhir ≤ $days hari", 'count' => $licences->count(), 'url' => $url, 'tone' => 'warn', 'detail' => $licences->take(3)->implode(', ')];

        $kpis = [];
        if ($user->can('harga-beli.lihat')) { // nilai persediaan memakai harga pokok rata-rata, yang hanya boleh dilihat pemegang izin ini
            $value = Item::whereNotIn('kind', Item::NON_STOCK)->selectRaw('COALESCE(SUM(avg_cost * GREATEST(COALESCE('.self::ON_HAND.', 0), 0)), 0) as v')->value('v');
            $kpis[] = ['label' => 'Nilai persediaan', 'value' => Money::rp($value), 'hint' => 'Harga pokok rata-rata × stok', 'url' => $url, 'priority' => 20];
        }

        return ['kpis' => $kpis, 'tasks' => $tasks];
    }
}
