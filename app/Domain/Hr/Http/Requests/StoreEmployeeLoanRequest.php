<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Support\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class StoreEmployeeLoanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) Staff::of($this->user());
    }

    /** Jumlah rupiah diketik bebas ("5.000.000"); yang dipakai hanya angkanya. */
    protected function prepareForValidation(): void
    {
        is_string($this->amount) && $this->merge(['amount' => preg_replace('/\D/', '', $this->amount)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1'],
            'installments' => ['required', 'integer', 'min:1', 'max:'.EmployeeLoan::MAX_INSTALLMENTS],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['amount' => 'jumlah pinjaman', 'installments' => 'lama cicilan', 'reason' => 'keperluan'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $employee = Staff::of($this->user()) ?? abort(403);
            $problem = EmployeeLoan::problem($employee->loadMissing('compensation.items.component'), (float) $this->input('amount'), (int) $this->input('installments'));
            $problem && $validator->errors()->add('amount', $problem);
        }];
    }
}
