<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\Employee;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ContractRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('karyawan.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(Employee::EMPLOYMENT))],
            'number' => ['nullable', 'string', 'max:255'],
            'start_date' => ['required', 'date'],
            'end_date' => [Rule::requiredIf(fn () => in_array($this->input('type'), ['pkwt', 'magang', 'probation'], true)), 'nullable', 'date', 'after:start_date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['type' => 'jenis', 'number' => 'nomor perjanjian', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal berakhir'];
    }
}
