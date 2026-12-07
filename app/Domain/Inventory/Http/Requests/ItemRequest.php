<?php

namespace App\Domain\Inventory\Http\Requests;

use App\Domain\Inventory\Models\Item;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class ItemRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:160'],
            'sku' => ['required', 'string', 'max:40', Rule::unique('items', 'sku')->ignore($this->route('item'))],
            'kind' => ['required', Rule::in(array_keys(Item::KINDS))],
            'brand_id' => ['nullable', Rule::exists('partners', 'id')->where('type', 'brand')],
            'model' => ['nullable', 'string', 'max:255'],
            'product_category_id' => ['nullable', Rule::exists('product_categories', 'id')],
            'unit' => ['required', 'string', 'max:16'],
            'tracking' => ['required', Rule::in(array_keys(Item::TRACKING))],
            'sell_price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'min_stock' => ['required', 'numeric', 'min:0', 'max:9999999999'],
            'warranty_months' => ['required', 'integer', 'min:0', 'max:1200'],
            'registration_no' => ['nullable', 'string', 'max:60'],
            'registration_expires' => ['nullable', 'date'],
            'tax_exempt' => ['boolean'],
            'is_active' => ['boolean'],
            'description' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama barang', 'product_category_id' => 'kategori', 'brand_id' => 'merek', 'sku' => 'kode (SKU)', 'kind' => 'jenis', 'unit' => 'satuan', 'tracking' => 'pelacakan stok', 'sell_price' => 'harga jual', 'min_stock' => 'stok minimum', 'warranty_months' => 'garansi'];
    }
}
