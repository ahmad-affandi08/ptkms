<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemakaian saldo kredit sebuah retur penjualan: dipakai membayar faktur (`invoice`) atau dikembalikan ke pelanggan (`refund`).
 *
 * @property string $kind
 * @property float $amount
 * @property CarbonInterface $used_on
 */
class SalesReturnCreditUse extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'used_on' => 'date'];
    }

    /** @return BelongsTo<SalesReturn, $this> */
    public function salesReturn(): BelongsTo
    {
        return $this->belongsTo(SalesReturn::class);
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
