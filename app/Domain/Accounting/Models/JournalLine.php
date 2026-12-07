<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Support\Dashboard;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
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
        // Angka dasbor Akuntansi disimpan 60 detik; jurnal baru langsung membuatnya basi.
        static::created(fn () => [Cache::forget(Dashboard::CACHE_KEY), Cache::forget(Dashboard::STATS_CACHE_KEY)]);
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
