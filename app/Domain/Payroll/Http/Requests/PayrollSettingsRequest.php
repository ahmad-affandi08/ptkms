<?php

namespace App\Domain\Payroll\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class PayrollSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gaji.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $pct = ['required', 'numeric', 'min:0', 'max:100'];
        $cap = ['required', 'integer', 'min:1', 'max:1000000000'];

        return [
            'kes_employer_pct' => $pct, 'kes_employee_pct' => $pct, 'kes_cap' => $cap,
            'jht_employer_pct' => $pct, 'jht_employee_pct' => $pct,
            'jp_employer_pct' => $pct, 'jp_employee_pct' => $pct, 'jp_cap' => $cap,
            'jkk_rate' => $pct, 'jkm_pct' => $pct,
            'overtime_divisor' => ['required', 'integer', 'min:1', 'max:500'],
            'absence_deduction' => ['required', 'boolean'],
            'thr_round_days' => ['required', 'integer', 'min:0', 'max:30'],
            'pay_day' => ['required', 'integer', 'min:1', 'max:28'],
            'net_round' => ['required', 'integer', 'min:1', 'max:100000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'kes_employer_pct' => 'iuran BPJS Kesehatan perusahaan', 'kes_employee_pct' => 'iuran BPJS Kesehatan karyawan', 'kes_cap' => 'batas upah BPJS Kesehatan',
            'jht_employer_pct' => 'iuran JHT perusahaan', 'jht_employee_pct' => 'iuran JHT karyawan',
            'jp_employer_pct' => 'iuran JP perusahaan', 'jp_employee_pct' => 'iuran JP karyawan', 'jp_cap' => 'batas upah JP',
            'jkk_rate' => 'tarif JKK umum', 'jkm_pct' => 'iuran JKM', 'overtime_divisor' => 'pembagi upah lembur',
            'absence_deduction' => 'potongan alfa', 'thr_round_days' => 'pembulatan hari sisa THR', 'pay_day' => 'tanggal gaji', 'net_round' => 'pembulatan gaji bersih',
        ];
    }
}
