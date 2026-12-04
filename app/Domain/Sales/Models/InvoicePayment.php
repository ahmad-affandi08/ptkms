<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $paid_on
 */
class InvoicePayment extends Model
{
    use Audited;

    public const METHODS = ['transfer' => 'Transfer bank', 'cash' => 'Tunai', 'giro' => 'Giro / cek', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'float'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }
}
