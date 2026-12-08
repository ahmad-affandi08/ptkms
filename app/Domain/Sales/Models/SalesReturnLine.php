<?php

namespace App\Domain\Sales\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property float $qty
 * @property float $unit_price
 * @property float $line_total
 * @property float $unit_cost
 * @property bool $restock
 * @property int|null $item_id
 * @property int|null $batch_id
 * @property list<array{no: string, delivered_on: string|null, warranty_until: string|null}>|null $serials
 */
class SalesReturnLine extends Model
{
    use PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'line_total' => 'float', 'unit_cost' => 'float', 'restock' => 'boolean', 'serials' => 'array'];
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function parentDocument(): ?SalesReturn
    {
        return $this->salesReturn;
    }
}
