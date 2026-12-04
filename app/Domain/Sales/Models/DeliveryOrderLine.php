<?php

namespace App\Domain\Sales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;

/**
 * @property list<string>|null $serials
 */
class DeliveryOrderLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(fn (self $line) => $line->item_id ??= SalesOrderLine::whereKey($line->sales_order_line_id)->value('item_id'));
    }

    protected function casts(): array
    {
        return ['qty' => 'float', 'serials' => 'array'];
    }

    /** @return BelongsTo<SalesOrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(SalesOrderLine::class, 'sales_order_line_id');
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<DeliveryOrder, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    /** @return BelongsTo<StockBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class);
    }
}
