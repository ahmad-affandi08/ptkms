<?php

namespace App\Domain\Sales\Http\Requests;

use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class OpportunityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('penjualan.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::in(Customer::visibleTo($this->user())->pluck('id')->all())],
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'expected_close' => ['nullable', 'date'],
            'stage' => ['required', Rule::in(array_keys(Opportunity::STAGES))],
            'source' => ['nullable', Rule::in(array_keys(Opportunity::SOURCES))],
            'lost_reason' => [Rule::requiredIf($this->input('stage') === 'lost'), 'nullable', 'string', 'max:255'],
        ];
    }
}
