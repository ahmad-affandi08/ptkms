<?php

namespace App\Domain\Sales\Http\Requests;

use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Support\Biz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CrmActivityRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('pelanggan.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', Rule::in(Customer::visibleTo($this->user())->pluck('id')->all())],
            'type' => ['required', Rule::in(array_keys(CrmActivity::TYPES))],
            'happened_at' => ['required', 'date'],
            'summary' => ['required', 'string', 'max:255'],
            'next_follow_up' => ['nullable', 'date', 'after_or_equal:'.Biz::today()->toDateString()],
        ];
    }
}
