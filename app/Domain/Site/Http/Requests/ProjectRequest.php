<?php

namespace App\Domain\Site\Http\Requests;

use App\Domain\Sales\Models\Customer;

class ProjectRequest extends ContentRequest
{
    protected function richFields(): array
    {
        return ['body'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->localized('title', true),
            ...$this->localized('excerpt', false, 300),
            ...$this->localized('body', false, 200000),
            'customer_id' => Customer::linkRules(),
            'client' => ['nullable', 'string', 'max:200'],
            'location' => ['nullable', 'string', 'max:200'],
            'year' => ['nullable', 'integer', 'min:1990', 'max:2100'],
            'is_published' => ['sometimes', 'boolean'],
            ...$this->images(),
        ];
    }
}
