<?php

namespace App\Domain\Site\Http\Requests;

class GalleryItemRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->images(1, required: true),
            ...$this->localized('caption', false, 300),
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
