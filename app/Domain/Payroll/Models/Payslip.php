<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Hr\Models\Employee;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $base_salary
 * @property string $fixed_allowance
 * @property string $other_allowance
 * @property string $overtime
 * @property string $bonus
 * @property string $thr
 * @property string $gross_cash
 * @property string $jkk
 * @property string $jkm
 * @property string $kes_employer
 * @property string $jht_employer
 * @property string $jp_employer
 * @property string $kes_employee
 * @property string $jht_employee
 * @property string $jp_employee
 * @property string $tax_allowance
 * @property string $taxable_gross
 * @property string $pph21
 * @property string $deductions_other
 * @property string $net_pay
 * @property array<string, mixed>|null $details
 *
 * Slip gaji satu karyawan dalam satu periode: salinan angka saat dihitung (tidak berubah bila data karyawan berubah). */
class Payslip extends Model
{
    public const MONEY = ['base_salary', 'fixed_allowance', 'other_allowance', 'overtime', 'bonus', 'thr', 'gross_cash', 'jkk', 'jkm', 'kes_employer', 'jht_employer', 'jp_employer',
        'kes_employee', 'jht_employee', 'jp_employee', 'tax_allowance', 'taxable_gross', 'pph21', 'deductions_other', 'net_pay'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            ...array_fill_keys(self::MONEY, 'decimal:2'),
            'join_date' => 'date', 'prorate' => 'decimal:4', 'tax_id_missing' => 'boolean', 'details' => 'array',
        ];
    }

    /**
     * Karyawan hanya melihat slipnya sendiri dan hanya yang periodenya sudah disetujui; pemegang gaji.lihat melihat semua.
     *
     * @param  Builder<Payslip>  $query
     * @return Builder<Payslip>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('gaji.lihat')) {
            return $query;
        }

        return $query->where('employee_id', $user->employee->id ?? 0)->whereHas('run', fn (Builder $q) => $q->published());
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

    /** @return HasMany<PayslipLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PayslipLine::class)->orderBy('sort');
    }

    /** Total iuran BPJS yang dibayar perusahaan. */
    public function employerBpjs(): float
    {
        return (float) $this->jkk + (float) $this->jkm + (float) $this->kes_employer + (float) $this->jht_employer + (float) $this->jp_employer;
    }
}
