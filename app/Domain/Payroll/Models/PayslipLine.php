<?php

namespace App\Domain\Payroll\Models;

use Illuminate\Database\Eloquent\Model;

class PayslipLine extends Model
{
    public $timestamps = false;

    protected $fillable = ['payslip_id', 'kind', 'code', 'label', 'amount', 'sort'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
