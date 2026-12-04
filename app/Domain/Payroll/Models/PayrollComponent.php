<?php

namespace App\Domain\Payroll\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

/** Jenis tunjangan tetap per karyawan (jabatan, transport, makan, dan sebagainya). */
class PayrollComponent extends Model
{
    use Audited;

    protected $fillable = ['code', 'name', 'in_wage', 'taxable', 'is_active', 'sort'];

    protected function casts(): array
    {
        return ['in_wage' => 'boolean', 'taxable' => 'boolean', 'is_active' => 'boolean'];
    }
}
