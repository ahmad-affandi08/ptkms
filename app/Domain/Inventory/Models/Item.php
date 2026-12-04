<?php

namespace App\Domain\Inventory\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property CarbonInterface|null $registration_expires
 */
class Item extends Model
{
    use Audited;

    public const KINDS = ['equipment' => 'Alat kesehatan', 'spare_part' => 'Suku cadang', 'consumable' => 'Habis pakai', 'service' => 'Jasa (tanpa stok)'];

    public const TRACKING = ['none' => 'Tanpa pelacakan', 'serial' => 'Nomor seri', 'batch' => 'Nomor batch + kedaluwarsa'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['sell_price' => 'float', 'avg_cost' => 'float', 'min_stock' => 'float', 'tax_exempt' => 'boolean', 'is_active' => 'boolean', 'registration_expires' => 'date'];
    }

    /** @return HasMany<StockMovement, $this> */
    public function movements(): HasMany
    {
        return $this->hasMany(StockMovement::class);
    }

    /** @return HasMany<StockBatch, $this> */
    public function batches(): HasMany
    {
        return $this->hasMany(StockBatch::class);
    }

    /** @return HasMany<StockSerial, $this> */
    public function serials(): HasMany
    {
        return $this->hasMany(StockSerial::class);
    }

    public function tracksStock(): bool
    {
        return $this->kind !== 'service';
    }

    public function onHand(?int $warehouseId = null, ?int $batchId = null): float
    {
        return (float) $this->movements()->when($warehouseId, fn ($q) => $q->where('warehouse_id', $warehouseId))->when($batchId, fn ($q) => $q->where('batch_id', $batchId))->sum('qty');
    }
}
