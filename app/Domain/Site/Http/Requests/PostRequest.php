<?php

namespace App\Domain\Site\Http\Requests;

class PostRequest extends ContentRequest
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
            ...$this->localized('body', true, 200000),
            'published_at' => ['nullable', 'date'],
            ...$this->images(1),
            ...$this->seo(),
        ];
    }
}
