<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Sales\Models\Customer;
use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface|null $warranty_until
 * @property CarbonInterface|null $delivered_on
 */
class StockSerial extends Model
{
    use Audited;

    public const STATUSES = ['in_stock' => 'Di gudang', 'sold' => 'Terjual', 'scrapped' => 'Dihapus (rusak)', 'returned' => 'Dikembalikan ke pemasok'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['delivered_on' => 'date', 'warranty_until' => 'date'];
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }
}
