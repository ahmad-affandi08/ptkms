<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class FinanceVoucherItem extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }

    protected static function booted(): void
    {
        static::saved(fn (self $item) => $item->voucher->refreshTotal());
        static::deleted(fn (self $item) => $item->voucher?->refreshTotal());
    }

    /** @return BelongsTo<FinanceVoucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FinanceVoucher::class, 'finance_voucher_id');
    }
}
