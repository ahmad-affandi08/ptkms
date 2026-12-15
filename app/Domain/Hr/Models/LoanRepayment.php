<?php

namespace App\Domain\Hr\Models;

use App\Domain\Payroll\Models\PayrollRun;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Cicilan pinjaman yang sudah terpotong di satu periode gaji yang disetujui. */
class LoanRepayment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }
}
