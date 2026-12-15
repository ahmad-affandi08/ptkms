<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Hr\Models\Employee;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Tambahan atau potongan sekali untuk satu karyawan di satu periode: bonus, THR, kasbon, dan sebagainya. */
class PayrollAdjustment extends Model
{
    use Audited;

    public const TYPES = ['bonus' => 'Bonus', 'thr' => 'THR', 'kasbon' => 'Kasbon / cicilan pinjaman', 'potongan' => 'Potongan lain', 'other' => 'Lainnya'];

    protected $fillable = ['payroll_run_id', 'employee_id', 'employee_loan_id', 'kind', 'type', 'label', 'amount', 'taxable', 'created_by'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'taxable' => 'boolean'];
    }

    /** @return BelongsTo<PayrollRun, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class, 'payroll_run_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }
}
