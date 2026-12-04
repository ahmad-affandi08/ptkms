<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $start_date
 * @property CarbonInterface|null $end_date
 */
class EmployeeContract extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date'];
    }

    protected static function booted(): void
    {
        // Kontrak terbaru menentukan status kepegawaian dan tanggal berakhir di profil karyawan.
        static::saved(function (self $contract) {
            $latest = static::where('employee_id', $contract->employee_id)->orderByDesc('start_date')->orderByDesc('id')->first();
            $latest?->is($contract) && $contract->employee->update(['employment_status' => $contract->type, 'contract_end_date' => $contract->end_date]);
        });
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
