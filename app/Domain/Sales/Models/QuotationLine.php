<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedLine;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Domain\Inventory\Models\Item;

class QuotationLine extends Model
{
    use Audited, PricedLine;

    public $timestamps = false;

    protected $guarded = [];

    protected static function booted(): void
    {
        // Harga pokok diambil di server, bukan dari form: sales tidak boleh melihatnya.
        static::saving(function (self $line) {
            $line->item_id && ! (float) $line->cost && $line->cost = (float) Item::whereKey($line->item_id)->value('avg_cost');
        });
    }

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_price' => 'float', 'discount_pct' => 'float', 'tax_rate' => 'float', 'cost' => 'float', 'line_total' => 'float'];
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    public function parentDocument(): ?Quotation
    {
        return $this->quotation;
    }
}
