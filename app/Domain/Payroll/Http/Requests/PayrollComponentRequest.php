<?php

namespace App\Domain\Payroll\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PayrollComponentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gaji.kelola');
    }

    /** Kode dirapikan dulu: huruf besar, tanpa spasi di ujung (spasi di tengah ditolak aturan regex). */
    protected function prepareForValidation(): void
    {
        is_string($this->code) && $this->merge(['code' => mb_strtoupper(trim($this->code))]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:24', 'regex:/^[A-Z0-9_-]+$/', Rule::unique('payroll_components', 'code')->ignore($this->route('component'))],
            'name' => ['required', 'string', 'max:100'],
            'in_wage' => ['required', 'boolean'],
            'taxable' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['code.regex' => 'Kode hanya boleh huruf besar, angka, garis bawah, atau tanda hubung, tanpa spasi.'];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['code' => 'kode', 'name' => 'nama', 'in_wage' => 'upah tetap', 'taxable' => 'kena pajak', 'is_active' => 'aktif'];
    }
}
