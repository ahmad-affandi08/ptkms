<?php

namespace App\Domain\Hr\Models;

use Illuminate\Database\Eloquent\Model;

/** Cicilan pinjaman yang sudah terpotong di satu periode gaji yang disetujui. */
class LoanRepayment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float'];
    }
}
