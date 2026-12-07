<?php

namespace App\Domain\Site\Http\Requests;

use Illuminate\Validation\Rule;

/** Bagian "Tampil di website" pada barang: izin `konten.kelola` ditegakkan middleware rute. */
class ItemWebsiteRequest extends ContentRequest
{
    protected function richFields(): array
    {
        return ['web_description'];
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'product_category_id' => ['nullable', Rule::exists('product_categories', 'id')],
            ...$this->localized('excerpt', false, 300),
            ...$this->localized('web_description', false, 200000),
            'specs' => ['nullable', 'array', 'max:60'],
            'specs.*.label' => ['required', 'string', 'max:200'],
            'specs.*.value' => ['required', 'string', 'max:500'],
            'is_published' => ['sometimes', 'boolean'],
            'is_featured' => ['sometimes', 'boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'demo_url' => ['nullable', 'url', 'max:500'],
            'tokopedia_url' => ['nullable', 'url', 'max:500'],
            'shopee_url' => ['nullable', 'url', 'max:500'],
            ...$this->images(),
            ...$this->seo(),
        ];
    }
}
