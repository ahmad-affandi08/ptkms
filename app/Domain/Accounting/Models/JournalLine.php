<?php

namespace App\Domain\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * @property float $debit
 * @property float $credit
 */
class JournalLine extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['debit' => 'float', 'credit' => 'float'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Baris jurnal tidak boleh diubah; buat jurnal pembalik.'));
        static::deleting(fn () => throw new LogicException('Baris jurnal tidak boleh dihapus; buat jurnal pembalik.'));
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }
}
