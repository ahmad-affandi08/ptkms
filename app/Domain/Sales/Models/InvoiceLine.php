<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoiceLine extends Model
{
    use Audited, PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'line_total' => 'float'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    public function parentDocument(): ?Invoice
    {
        return $this->invoice;
    }
}
