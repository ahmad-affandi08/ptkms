<?php

namespace App\Models\Concerns;

/** Dokumen dengan baris berharga (penawaran, pesanan, faktur): subtotal, diskon, pajak, dan total dihitung dari barisnya. */
trait PricedDocument
{
    public function recalculate(): void
    {
        $lines = $this->lines()->get(['qty', 'unit_price', 'line_total', 'tax_rate']);
        $gross = $lines->sum(fn ($l) => (float) $l->qty * (float) $l->unit_price);
        $net = (float) $lines->sum('line_total');
        $tax = round((float) $lines->sum(fn ($l) => (float) $l->line_total * (float) $l->tax_rate / 100), 2);

        $this->forceFill(['subtotal' => round($gross, 2), 'discount_total' => round($gross - $net, 2), 'tax_total' => $tax, 'total' => round($net + $tax, 2)])->saveQuietly();
    }
}
