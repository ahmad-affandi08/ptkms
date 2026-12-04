<?php

namespace App\Domain\Inventory\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use LogicException;

/**
 * Buku besar stok: baris hanya ditambah. Koreksi lewat baris baru (penyesuaian stok), tidak lewat ubah/hapus.
 *
 * @property CarbonInterface $moved_at
 */
class StockMovement extends Model
{
    public const TYPES = ['receipt' => 'Barang masuk', 'delivery' => 'Pengiriman', 'adjustment' => 'Penyesuaian', 'return' => 'Retur'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['qty' => 'float', 'unit_cost' => 'float', 'moved_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Pergerakan stok tidak boleh diubah.'));
        static::deleting(fn () => throw new LogicException('Pergerakan stok tidak boleh dihapus.'));
    }

    /** @return BelongsTo<Item, $this> */
    public function item(): BelongsTo
    {
        return $this->belongsTo(Item::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<StockBatch, $this> */
    public function batch(): BelongsTo
    {
        return $this->belongsTo(StockBatch::class);
    }

    /** @return BelongsTo<StockSerial, $this> */
    public function serial(): BelongsTo
    {
        return $this->belongsTo(StockSerial::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }
}
