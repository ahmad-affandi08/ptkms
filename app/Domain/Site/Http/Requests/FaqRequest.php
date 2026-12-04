<?php

namespace App\Domain\Site\Http\Requests;

class FaqRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->localized('question', true, 300),
            ...$this->localized('answer', true, 5000),
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
