<?php

namespace App\Models\Concerns;

use App\Domain\Accounting\Support\Fx;

/** Dokumen yang angkanya dalam mata uang dokumen (`currency`) dengan kurs ke rupiah saat dibuat (`exchange_rate`). */
trait HasCurrency
{
    public function isForeign(): bool
    {
        return ! Fx::isBase($this->getAttribute('currency'));
    }

    /** Angka dokumen dalam rupiah menurut kurs dokumen. */
    public function toBase(float $amount): float
    {
        return Fx::base($amount, (float) ($this->getAttribute('exchange_rate') ?: 1));
    }

    public function rateValue(): float
    {
        return (float) ($this->getAttribute('exchange_rate') ?: 1);
    }
}
