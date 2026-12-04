<?php

namespace App\Domain\Payroll\Models;

use App\Domain\Hr\Models\Employee;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/** Gaji dan pengaturan pajak/BPJS satu karyawan. Nilai gaji tidak ikut log audit (seperti data sensitif karyawan). */
class Compensation extends Model
{
    use LogsActivity;

    protected $table = 'employee_compensations';

    public const TAX_BORNE = ['employee' => 'Dipotong dari gaji karyawan', 'company' => 'Ditanggung perusahaan (tunjangan pajak)'];

    protected $fillable = ['employee_id', 'base_salary', 'tax_status', 'tax_borne_by', 'bpjs_kes', 'bpjs_jht', 'bpjs_jp', 'bpjs_jkk', 'bpjs_jkm', 'jkk_rate', 'notes'];

    protected function casts(): array
    {
        return [
            'base_salary' => 'decimal:2', 'jkk_rate' => 'decimal:2',
            'bpjs_kes' => 'boolean', 'bpjs_jht' => 'boolean', 'bpjs_jp' => 'boolean', 'bpjs_jkk' => 'boolean', 'bpjs_jkm' => 'boolean',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->logOnly(['tax_status', 'tax_borne_by', 'bpjs_kes', 'bpjs_jht', 'bpjs_jp', 'bpjs_jkk', 'bpjs_jkm', 'jkk_rate'])->logOnlyDirty()->dontSubmitEmptyLogs();
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return HasMany<CompensationItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(CompensationItem::class, 'compensation_id');
    }

    /** @return array{kes: bool, jht: bool, jp: bool, jkk: bool, jkm: bool, jkk_rate: float|null} */
    public function bpjs(): array
    {
        return ['kes' => $this->bpjs_kes, 'jht' => $this->bpjs_jht, 'jp' => $this->bpjs_jp, 'jkk' => $this->bpjs_jkk, 'jkm' => $this->bpjs_jkm,
            'jkk_rate' => $this->jkk_rate === null ? null : (float) $this->jkk_rate];
    }
}
