<?php

namespace App\Domain\Sales\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderLine extends Model
{
    use Audited, PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'qty_delivered' => 'float', 'qty_invoiced' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'line_total' => 'float'];
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function parentDocument(): ?SalesOrder
    {
        return $this->order;
    }

    public function remainingToDeliver(): float
    {
        return max(0, $this->qty - $this->qty_delivered);
    }

    public function remainingToInvoice(): float
    {
        return max(0, $this->qty_delivered - $this->qty_invoiced);
    }
}
