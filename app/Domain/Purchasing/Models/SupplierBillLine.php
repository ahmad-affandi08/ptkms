<?php

namespace App\Domain\Purchasing\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property float $qty
 * @property float $unit_price
 * @property float $tax_rate
 * @property float $line_total
 * @property string $description
 * @property string $unit
 * @property float $discount_pct
 * @property int|null $purchase_order_line_id
 */
class SupplierBillLine extends Model
{
    use Audited, PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'line_total' => 'float'];
    }

    /** @return BelongsTo<SupplierBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    /** @return BelongsTo<PurchaseOrderLine, $this> */
    public function orderLine(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrderLine::class, 'purchase_order_line_id');
    }

    public function parentDocument(): ?SupplierBill
    {
        return $this->bill;
    }

    public function netUnit(): float
    {
        return round($this->unit_price * (1 - $this->discount_pct / 100), 4);
    }
}
