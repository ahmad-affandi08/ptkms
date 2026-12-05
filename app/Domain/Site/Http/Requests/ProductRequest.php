<?php

namespace App\Domain\Site\Http\Requests;

use App\Domain\Site\Models\Product;
use Illuminate\Validation\Rule;

class ProductRequest extends ContentRequest
{
    protected function richFields(): array
    {
        return ['description'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(Product::TYPES))],
            'name' => ['required', 'string', 'max:200'],
            'model' => ['nullable', 'string', 'max:200'],
            'akl_number' => ['nullable', 'string', 'max:200'],
            'product_category_id' => ['nullable', Rule::exists('product_categories', 'id')],
            'brand_id' => ['nullable', Rule::exists('partners', 'id')->where('type', 'brand')],
            ...$this->localized('excerpt', false, 300),
            ...$this->localized('description', false, 200000),
            'specs' => ['nullable', 'array', 'max:60'],
            'specs.*.label' => ['required', 'string', 'max:200'],
            'specs.*.value' => ['required', 'string', 'max:500'],
            'is_published' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'demo_url' => ['nullable', 'url', 'max:500'],
            'tokopedia_url' => ['nullable', 'url', 'max:500'],
            'shopee_url' => ['nullable', 'url', 'max:500'],
            ...$this->images(),
            ...$this->seo(),
        ];
    }
}
