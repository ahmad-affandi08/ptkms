<?php

namespace App\Domain\Inventory\Http\Requests;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockAdjustmentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'adjusted_on' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', Rule::exists('items', 'id')->where(fn ($q) => $q->where('tracking', '!=', 'serial')->whereNotIn('kind', Item::NON_STOCK))],
            'lines.*.batch_id' => ['nullable', 'integer'],
            'lines.*.qty_diff' => ['required', 'numeric', 'min:-9999999999', 'max:9999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['warehouse_id' => 'gudang', 'adjusted_on' => 'tanggal', 'reason' => 'alasan', 'lines' => 'selisih stok', 'lines.*.item_id' => 'barang', 'lines.*.batch_id' => 'batch', 'lines.*.qty_diff' => 'selisih'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $items = Item::whereIn('id', array_column((array) $this->input('lines'), 'item_id'))->get()->keyBy('id');
            foreach ((array) $this->input('lines') as $i => $line) {
                if ($items[$line['item_id']]->tracking !== 'batch') {
                    continue;
                }
                blank($line['batch_id'] ?? null) && $validator->errors()->add("lines.$i.batch_id", 'Batch wajib dipilih.');
                filled($line['batch_id'] ?? null) && ! StockBatch::whereKey($line['batch_id'])->where('item_id', $line['item_id'])->exists() && $validator->errors()->add("lines.$i.batch_id", 'Batch tidak valid untuk barang ini.');
            }
        }];
    }

    /** @return list<array<string, mixed>> */
    public function lines(): array
    {
        $items = Item::whereIn('id', array_column((array) $this->validated('lines'), 'item_id'))->get()->keyBy('id');

        return array_map(fn (array $line) => [
            'item_id' => $line['item_id'], 'qty_diff' => $line['qty_diff'], 'batch_id' => $items[$line['item_id']]->tracking === 'batch' ? $line['batch_id'] : null,
        ], array_values($this->validated('lines')));
    }
}
