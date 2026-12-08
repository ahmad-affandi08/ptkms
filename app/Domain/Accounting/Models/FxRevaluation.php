<?php

namespace App\Domain\Accounting\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revaluasi saldo piutang dan utang valuta asing pada satu tanggal (akhir periode). Jurnalnya dibalik otomatis sehari sesudahnya, jadi pelunasan
 * berikutnya tetap dihitung dari nilai buku pada kurs dokumen.
 *
 * @property CarbonInterface $as_of
 * @property float $receivable_adjustment
 * @property float $payable_adjustment
 * @property int|null $journal_id
 * @property int|null $reversal_journal_id
 */
class FxRevaluation extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['as_of' => 'date', 'receivable_adjustment' => 'float', 'payable_adjustment' => 'float'];
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }

    /** @return BelongsTo<Journal, $this> */
    public function reversalJournal(): BelongsTo
    {
        return $this->belongsTo(Journal::class, 'reversal_journal_id');
    }

    /**
     * Revaluasi yang jurnal baliknya belum berlaku pada tanggal itu (bertanggal sama atau setelahnya).
     *
     * @param  Builder<FxRevaluation>  $query
     * @return Builder<FxRevaluation>
     */
    public function scopeStillActive(Builder $query, CarbonInterface $date): Builder
    {
        return $query->whereDate('as_of', '>=', $date->toDateString());
    }
}
