<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Saldo awal pajak tahun berjalan dari penggajian sebelum sistem ini. */
class Opening extends Model
{
    protected $table = 'payroll_openings';

    protected $fillable = ['employee_id', 'year', 'months', 'gross', 'deductions', 'pph21'];

    protected function casts(): array
    {
        return ['gross' => 'decimal:2', 'deductions' => 'decimal:2', 'pph21' => 'decimal:2'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
