<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Support\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class StoreExpenseClaimRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) Staff::of($this->user());
    }

    /** Jumlah rupiah diketik bebas ("1.250.000"); yang dipakai hanya angkanya. */
    protected function prepareForValidation(): void
    {
        is_string($this->amount) && $this->merge(['amount' => preg_replace('/\D/', '', $this->amount)]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'spent_on' => ['required', 'date_format:Y-m-d'],
            'category' => ['required', Rule::in(array_keys(ExpenseClaim::CATEGORIES))],
            'amount' => ['required', 'integer', 'min:1'],
            'description' => ['required', 'string', 'max:255'],
            'receipts' => ['required', 'array', 'min:1', 'max:'.ExpenseClaim::MAX_RECEIPTS],
            'receipts.*' => ['file', 'mimes:jpg,jpeg,png', 'max:5120'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['spent_on' => 'tanggal pengeluaran', 'category' => 'jenis klaim', 'amount' => 'jumlah', 'description' => 'keterangan', 'receipts' => 'foto bukti', 'receipts.*' => 'foto bukti'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $problem = ExpenseClaim::problem(Carbon::parse($this->input('spent_on')), (float) $this->input('amount'));
            $problem && $validator->errors()->add('amount', $problem);
        }];
    }
}
