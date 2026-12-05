<?php

namespace App\Domain\Site\Http\Requests;

class ServiceRequest extends ContentRequest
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
            'is_published' => ['sometimes', 'boolean'],
            ...$this->images(),
            ...$this->seo(),
        ];
    }
}
