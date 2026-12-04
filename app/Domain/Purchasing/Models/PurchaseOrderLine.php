<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Inventory\Models\Item;
use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property float $qty
 * @property float $qty_received
 * @property float $qty_billed
 * @property float $unit_price
 * @property float $tax_rate
 * @property float $line_total
 * @property string $description
 * @property string $unit
 * @property float $discount_pct
 */
class PurchaseOrderLine extends Model
{
    use Audited, PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'qty_received' => 'float', 'qty_billed' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'line_total' => 'float'];
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function parentDocument(): ?PurchaseOrder
    {
        return $this->order;
    }

    /** Harga satuan setelah diskon, sebelum pajak: dasar harga pokok barang. */
    public function netUnit(): float
    {
        return round($this->unit_price * (1 - $this->discount_pct / 100), 4);
    }

    public function remainingToReceive(): float
    {
        return round(max(0, $this->qty - $this->qty_received), 2);
    }

    /** Sudah diterima tetapi belum ditagih pemasok. */
    public function remainingToBill(): float
    {
        return round(max(0, $this->qty_received - $this->qty_billed), 2);
    }
}
