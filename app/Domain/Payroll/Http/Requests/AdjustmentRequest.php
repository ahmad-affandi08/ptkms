<?php

namespace App\Domain\Payroll\Http\Requests;

use App\Domain\Payroll\Http\Controllers\AdjustmentController;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Bonus, THR, kasbon, atau potongan sekali untuk satu karyawan pada satu periode. */
class AdjustmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var PayrollRun $run */
        $run = $this->route('run');

        return [
            'employee_id' => ['required', Rule::in(AdjustmentController::employeesFor($run)->modelKeys())],
            'kind' => ['required', Rule::in(['earning', 'deduction'])],
            'type' => ['required', Rule::in(array_keys(PayrollAdjustment::TYPES))],
            'label' => ['required', 'string', 'max:150'],
            'amount' => ['required', 'integer', 'min:1', 'max:999999999999'],
            'taxable' => ['nullable', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['employee_id' => 'karyawan', 'kind' => 'jenis', 'type' => 'tipe', 'label' => 'keterangan', 'amount' => 'jumlah', 'taxable' => 'kena pajak'];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['employee_id.in' => 'Karyawan ini belum punya gaji di periode ini (isi di Penggajian › Gaji Karyawan).', 'amount.integer' => 'Jumlah harus rupiah bulat.'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // Bonus dan THR menambah, kasbon dan potongan mengurangi; "lainnya" boleh keduanya.
            $kind = $this->input('kind');
            $type = $this->input('type');
            if (($kind === 'deduction' && in_array($type, ['bonus', 'thr'], true)) || ($kind === 'earning' && in_array($type, ['kasbon', 'potongan'], true))) {
                $validator->errors()->add('type', 'Tipe ini tidak cocok dengan jenis penyesuaian.');
            }
        }];
    }
}
