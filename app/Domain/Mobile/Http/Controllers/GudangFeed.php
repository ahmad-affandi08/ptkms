<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Hitungan pekerjaan gudang yang menunggu: draf penerimaan barang dan surat jalan yang belum dikirim. */
final class GudangFeed
{
    /** Pekerjaan yang boleh dikerjakan pengguna: draf penerimaan (stok.kelola) + surat jalan draf (pengiriman.kelola). Dua query hitung ringan. */
    public static function count(User $user): int
    {
        return ($user->can('stok.kelola') ? StockReceipt::where('status', 'draft')->count() : 0)
            + ($user->can('pengiriman.kelola') ? DeliveryOrder::visibleTo($user)->where('status', 'draft')->count() : 0);
    }

    /**
     * Barang aktif berstok yang jumlahnya di bawah minimum (hanya barang yang punya minimum). Rumus sama dengan filter "stok menipis" di desktop.
     *
     * @return Builder<Item>
     */
    public static function lowStock(): Builder
    {
        return Item::query()->where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->where('min_stock', '>', 0)
            ->whereRaw('COALESCE((select sum(qty) from stock_movements where stock_movements.item_id = items.id), 0) < items.min_stock');
    }
}
