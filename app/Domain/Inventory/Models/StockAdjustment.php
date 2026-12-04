<?php

namespace App\Domain\Inventory\Models;

use App\Models\Concerns\Audited;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Support\Stock;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use App\Models\User;

/**
 * Penyesuaian hasil opname untuk barang tanpa nomor seri. Barang bernomor seri berubah hanya lewat penerimaan atau status serinya.
 *
 * @property CarbonInterface $adjusted_on
 */
class StockAdjustment extends Model
{
    use Audited;

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['adjusted_on' => 'date'];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<StockAdjustmentLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockAdjustmentLine::class);
    }

    public function post(User $by): void
    {
        ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Dokumen kosong atau sudah diposting.');

        DB::transaction(function () use ($by) {
            foreach ($this->lines()->with('item')->get() as $line) {
                $item = $line->item;
                ($item->tracksStock() && $item->tracking !== 'serial') || throw new DomainException("{$item->name} tidak bisa disesuaikan di sini (jasa atau bernomor seri).");
                ($item->tracking === 'batch') === ($line->batch_id !== null) || throw new DomainException("{$item->name}: pilih batch untuk barang berbatch.");
                $diff = (float) $line->qty_diff;
                $diff != 0.0 || throw new DomainException("Selisih {$item->name} tidak boleh nol.");
                $diff < 0 && $item->onHand($this->warehouse_id, $line->batch_id) + $diff < 0 && throw new DomainException("Stok {$item->name} tidak cukup untuk dikurangi {$diff}.");
                Stock::move($item, $this->warehouse_id, $diff, 'adjustment', $by, $this, null, $line->batch_id, null, $this->reason);
            }
            $this->update(['status' => 'posted']);
            Ledger::adjustment($this);
        });
    }
}
