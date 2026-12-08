<?php

namespace App\Domain\Accounting\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Mata uang. IDR adalah mata uang dasar (kursnya selalu 1, tidak punya baris kurs).
 *
 * @property string $code
 * @property string $name
 * @property string $symbol
 * @property bool $is_active
 */
class Currency extends Model
{
    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** @return HasMany<ExchangeRate, $this> */
    public function rates(): HasMany
    {
        return $this->hasMany(ExchangeRate::class, 'currency_code')->orderByDesc('rate_date');
    }
}
