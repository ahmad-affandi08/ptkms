<?php

namespace App\Domain\Accounting\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $period
 * @property float $amount
 * @property int $journal_id
 */
class FixedAssetDepreciation extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['period' => 'date', 'amount' => 'float'];
    }

    /** @return BelongsTo<FixedAsset, $this> */
    public function asset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class, 'fixed_asset_id');
    }

    /** @return BelongsTo<Journal, $this> */
    public function journal(): BelongsTo
    {
        return $this->belongsTo(Journal::class);
    }
}
