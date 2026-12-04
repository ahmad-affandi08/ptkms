<?php

namespace App\Domain\Payroll\Http\Requests;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollComponent;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CompensationRequest extends FormRequest
{
    /** Status PTKP yang sah: TK/0..3 dan K/0..3. */
    public const TAX_STATUSES = ['TK/0', 'TK/1', 'TK/2', 'TK/3', 'K/0', 'K/1', 'K/2', 'K/3'];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gaji.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Employee $employee */
        $employee = $this->route('employee');
        $assigned = Compensation::where('employee_id', $employee->id)->first()?->items()->pluck('component_id')->all() ?? [];

        return [
            'base_salary' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'tax_status' => ['required', Rule::in(self::TAX_STATUSES)],
            'tax_borne_by' => ['required', Rule::in(array_keys(Compensation::TAX_BORNE))],
            'bpjs_kes' => ['required', 'boolean'],
            'bpjs_jht' => ['required', 'boolean'],
            'bpjs_jp' => ['required', 'boolean'],
            'bpjs_jkk' => ['required', 'boolean'],
            'bpjs_jkm' => ['required', 'boolean'],
            'jkk_rate' => ['nullable', 'numeric', 'min:0', 'max:5'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'items' => ['present', 'array', 'max:50'],
            // Komponen nonaktif hanya boleh dipertahankan bila sudah melekat pada karyawan ini.
            'items.*.component_id' => ['required', 'distinct', 'exists:payroll_components,id', function (string $attribute, mixed $value, Closure $fail) use ($assigned) {
                $active = PayrollComponent::whereKey($value)->value('is_active');
                $active || in_array((int) $value, $assigned, true) || $fail('Komponen yang dipilih tidak aktif.');
            }],
            'items.*.amount' => ['required', 'numeric', 'gt:0', 'max:9999999999'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'items.*.component_id.distinct' => 'Komponen tunjangan tidak boleh dipilih dua kali.',
            'items.*.component_id.required' => 'Pilih komponen tunjangan.',
            'items.*.amount.required' => 'Isi jumlah tunjangan.',
            'items.*.amount.gt' => 'Jumlah tunjangan harus lebih dari 0.',
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'base_salary' => 'gaji pokok', 'tax_status' => 'status PTKP', 'tax_borne_by' => 'penanggung pajak', 'jkk_rate' => 'tarif JKK',
            'notes' => 'catatan', 'items' => 'tunjangan', 'items.*.component_id' => 'komponen', 'items.*.amount' => 'jumlah',
        ];
    }
}
