<?php

namespace App\Domain\Inventory\Support;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockMovement;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;

/** Satu pintu untuk mengubah stok: semua pergerakan lewat sini, supaya buku besar konsisten. */
final class Stock
{
    public static function move(Item $item, int $warehouseId, float $qty, string $type, ?User $by = null, ?Model $source = null, ?float $cost = null, ?int $batchId = null, ?int $serialId = null, ?string $note = null, ?CarbonInterface $at = null): StockMovement
    {
        return StockMovement::create([
            'item_id' => $item->id, 'warehouse_id' => $warehouseId, 'qty' => $qty, 'type' => $type, 'unit_cost' => $cost, 'batch_id' => $batchId, 'serial_id' => $serialId,
            'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(), 'note' => $note, 'user_id' => $by?->id, 'moved_at' => $at ?? now(),
        ]);
    }

    /**
     * Kunci baris barang (urutan id tetap, tanpa deadlock) sebelum membaca stok dan harga pokok di dalam transaksi: dua dokumen yang menyentuh barang
     * yang sama tidak bisa sama-sama lolos cek stok atau menghitung harga pokok dari data basi.
     *
     * @param  iterable<int|null>  $itemIds
     */
    public static function lockItems(iterable $itemIds): void
    {
        $ids = collect($itemIds)->filter()->unique()->sort()->values();
        $ids->isNotEmpty() && Item::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
    }

    /** Harga pokok rata-rata bergerak: dihitung ulang tiap barang masuk dengan harga. */
    public static function receiveCost(Item $item, float $qty, float $cost): void
    {
        $onHand = max(0, $item->onHand());
        $total = $onHand + $qty;
        $cost > 0 && $total > 0 && $item->update(['avg_cost' => round(($onHand * $item->avg_cost + $qty * $cost) / $total, 2)]);
    }

    /**
     * Barang keluar dari batch yang paling cepat kedaluwarsa (FEFO) bila batch tidak dipilih.
     *
     * @return list<array{batch: StockBatch, qty: float}>
     */
    public static function allocateBatches(Item $item, int $warehouseId, float $qty, ?int $batchId = null): array
    {
        $batches = $item->batches()->when($batchId, fn ($q) => $q->whereKey($batchId))->orderByRaw('expiry_date is null, expiry_date')->orderBy('id')->get();
        $left = $qty;
        $plan = [];
        foreach ($batches as $batch) {
            $available = $item->onHand($warehouseId, $batch->id);
            if ($available <= 0) {
                continue;
            }
            $take = min($left, $available);
            $plan[] = ['batch' => $batch, 'qty' => $take];
            $left -= $take;
            if ($left <= 0) {
                break;
            }
        }

        $left > 0.0001 && throw new DomainException("Stok {$item->name} tidak cukup di gudang ini (kurang {$left}).");

        return $plan;
    }
}
