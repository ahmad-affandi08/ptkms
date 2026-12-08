<?php

namespace App\Domain\Purchasing\Http\Requests;

use App\Domain\Accounting\Support\Fx;
use App\Domain\Inventory\Models\Item;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PurchaseOrderRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', Rule::exists('suppliers', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'subject' => ['nullable', 'string', 'max:200'],
            'order_date' => ['required', 'date'],
            'currency' => ['nullable', Rule::exists('currencies', 'code')->where('is_active', true)],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'expected_date' => ['nullable', 'date', 'after_or_equal:order_date'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', Rule::exists('items', 'id')->where('is_active', true)->where(fn ($q) => $q->whereNotIn('kind', Item::NON_STOCK))],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'lines.*.unit' => ['required', 'string', 'max:16'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'pemasok', 'warehouse_id' => 'gudang', 'order_date' => 'tanggal pesanan', 'currency' => 'mata uang', 'exchange_rate' => 'kurs', 'expected_date' => 'perkiraan tiba', 'lines' => 'barang dipesan', 'lines.*.item_id' => 'barang',
            'lines.*.description' => 'deskripsi', 'lines.*.qty' => 'jumlah', 'lines.*.unit' => 'satuan', 'lines.*.unit_price' => 'harga beli', 'lines.*.discount_pct' => 'diskon', 'lines.*.tax_rate' => 'PPN',
        ];
    }

    /** @return array<string, mixed> */
    public function headerData(): array
    {
        $data = $this->safe()->only(['supplier_id', 'warehouse_id', 'subject', 'order_date', 'expected_date', 'terms', 'notes']);
        $currency = (string) ($this->input('currency') ?: Fx::BASE);
        $data['currency'] = $currency;
        $data['exchange_rate'] = Fx::resolve($currency, CarbonImmutable::parse($data['order_date']), $this->input('exchange_rate'));

        return $data;
    }

    /** @return list<array<string, mixed>> */
    public function lines(): array
    {
        return array_map(fn (array $l) => [
            'item_id' => $l['item_id'], 'description' => $l['description'], 'qty' => $l['qty'], 'unit' => $l['unit'], 'unit_price' => $l['unit_price'],
            'discount_pct' => $l['discount_pct'] ?? 0, 'tax_rate' => $l['tax_rate'] ?? 0,
        ], array_values($this->validated('lines')));
    }
}
