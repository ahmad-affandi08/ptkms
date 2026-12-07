<?php

namespace App\Domain\Hr\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu hari perjalanan: tujuan kunjungan dan rincian biayanya.
 *
 * @property CarbonInterface $date
 */
class BusinessTripDay extends Model
{
    /** Kolom biaya per hari, sesuai bagian F formulir. */
    public const COSTS = [
        'cost_transit' => 'Bus / travel / kereta', 'cost_local' => 'Ojek / taksi / taksi online', 'cost_rental' => 'Sewa sepeda motor / mobil',
        'cost_fuel' => 'BBM', 'cost_toll' => 'Parkir / tol', 'cost_other' => 'Lain-lain',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', ...array_fill_keys(array_keys(self::COSTS), 'float')];
    }

    /** @return BelongsTo<BusinessTrip, $this> */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(BusinessTrip::class, 'business_trip_id');
    }

    public function total(): float
    {
        return round(array_sum(array_map(fn (string $c) => (float) $this->getAttribute($c), array_keys(self::COSTS))), 2);
    }
}
