<?php

namespace App\Domain\Purchasing\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Pemakaian piutang ke pemasok dari retur pembelian: dipakai mengurangi tagihan (`bill`) atau diterima kembali sebagai uang (`refund`).
 *
 * @property string $kind
 * @property float $amount
 * @property CarbonInterface $used_on
 */
class PurchaseReturnCreditUse extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'used_on' => 'date'];
    }

    /** @return BelongsTo<PurchaseReturn, $this> */
    public function purchaseReturn(): BelongsTo
    {
        return $this->belongsTo(PurchaseReturn::class);
    }

    /** @return BelongsTo<SupplierBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }
}
