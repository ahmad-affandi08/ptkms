<?php

namespace App\Domain\Site\Http\Requests;

use App\Domain\Sales\Models\Customer;

class TestimonialRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'position' => ['nullable', 'string', 'max:200'],
            'customer_id' => Customer::linkRules(),
            'institution' => ['nullable', 'string', 'max:200'],
            ...$this->localized('quote', true, 2000),
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
