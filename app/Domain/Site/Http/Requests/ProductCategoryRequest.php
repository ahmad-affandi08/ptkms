<?php

namespace App\Domain\Site\Http\Requests;

class ProductCategoryRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return $this->localized('name', true);
    }
}
