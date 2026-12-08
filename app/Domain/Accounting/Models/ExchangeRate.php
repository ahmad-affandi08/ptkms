<?php

namespace App\Domain\Accounting\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Kurs harian: rupiah per 1 satuan mata uang. Kurs yang berlaku pada sebuah tanggal adalah kurs terakhir bertanggal sampai tanggal itu.
 *
 * @property string $currency_code
 * @property CarbonInterface $rate_date
 * @property float $rate
 */
class ExchangeRate extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rate_date' => 'date', 'rate' => 'float'];
    }
}
