<?php

namespace App\Models\Concerns;

/** Baris dokumen berharga: total baris = jumlah x harga x (1 - diskon), sebelum pajak. Induk menghitung ulang totalnya. */
trait PricedLine
{
    protected static function bootPricedLine(): void
    {
        static::saving(function ($line) {
            $line->line_total = round((float) $line->qty * (float) $line->unit_price * (1 - (float) $line->discount_pct / 100), 2);
        });
        static::saved(fn ($line) => $line->parentDocument()?->recalculate());
        static::deleted(fn ($line) => $line->parentDocument()?->recalculate());
    }

    /** Ulang tahun pajak per baris: pajak = total baris x tarif. */
    public function taxAmount(): float
    {
        return round((float) $this->line_total * (float) $this->tax_rate / 100, 2);
    }
}
