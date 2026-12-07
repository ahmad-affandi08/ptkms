<?php

namespace App\Domain\Accounting\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * @property CarbonInterface $date
 * @property float $amount
 * @property int|null $journal_line_id
 */
class BankStatementLine extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'amount' => 'float'];
    }
}
