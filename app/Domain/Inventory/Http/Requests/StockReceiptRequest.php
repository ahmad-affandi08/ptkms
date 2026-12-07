<?php

namespace App\Domain\Inventory\Http\Requests;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StockReceiptRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'received_on' => ['required', 'date'],
            'supplier_name' => ['nullable', 'string', 'max:255'],
            'supplier_doc_no' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.item_id' => ['required', Rule::exists('items', 'id')->where('is_active', true)->where(fn ($q) => $q->whereNotIn('kind', Item::NON_STOCK))],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'lines.*.unit_cost' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.batch_no' => ['nullable', 'string', 'max:64'],
            'lines.*.expiry_date' => ['nullable', 'date'],
            'lines.*.serials' => ['nullable', 'array'],
            'lines.*.serials.*' => ['string', 'max:80'],
            'lines.*.purchase_order_line_id' => ['nullable', 'integer'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'warehouse_id' => 'gudang', 'received_on' => 'tanggal terima', 'lines' => 'barang diterima', 'lines.*.item_id' => 'barang', 'lines.*.qty' => 'jumlah', 'lines.*.unit_cost' => 'harga beli',
            'lines.*.batch_no' => 'no. batch', 'lines.*.expiry_date' => 'kedaluwarsa', 'lines.*.serials' => 'nomor seri',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $items = Item::whereIn('id', array_column((array) $this->input('lines'), 'item_id'))->get()->keyBy('id');
            $receipt = $this->route('stock_receipt');
            $orderLines = $receipt instanceof StockReceipt && $receipt->purchase_order_id ? $receipt->purchaseOrder->lines()->pluck('id')->all() : [];

            foreach ((array) $this->input('lines') as $i => $line) {
                $tracking = $items[$line['item_id']]->tracking;
                $tracking === 'batch' && blank($line['batch_no'] ?? null) && $validator->errors()->add("lines.$i.batch_no", 'No. batch wajib diisi.');
                $tracking === 'batch' && blank($line['expiry_date'] ?? null) && $validator->errors()->add("lines.$i.expiry_date", 'Tanggal kedaluwarsa wajib diisi.');
                $tracking === 'serial' && blank(array_filter((array) ($line['serials'] ?? []))) && $validator->errors()->add("lines.$i.serials", 'Nomor seri wajib diisi (satu per unit).');
                // Baris dari pesanan pembelian hanya boleh menunjuk baris pesanan milik penerimaan ini.
                filled($line['purchase_order_line_id'] ?? null) && ! in_array((int) $line['purchase_order_line_id'], $orderLines, true) && $validator->errors()->add("lines.$i.purchase_order_line_id", 'Baris pesanan tidak valid.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function headerData(): array
    {
        return $this->safe()->only(['warehouse_id', 'received_on', 'supplier_name', 'supplier_doc_no', 'notes']);
    }

    /** @return list<array<string, mixed>> baris yang sudah dibersihkan menurut pelacakan barangnya */
    public function lines(): array
    {
        $items = Item::whereIn('id', array_column((array) $this->validated('lines'), 'item_id'))->get()->keyBy('id');

        return array_map(function (array $line) use ($items) {
            $tracking = $items[$line['item_id']]->tracking;

            return [
                'item_id' => $line['item_id'], 'qty' => $line['qty'], 'unit_cost' => $line['unit_cost'] ?? 0, 'purchase_order_line_id' => $line['purchase_order_line_id'] ?? null,
                'batch_no' => $tracking === 'batch' ? $line['batch_no'] : null, 'expiry_date' => $tracking === 'batch' ? $line['expiry_date'] : null,
                'serials' => $tracking === 'serial' ? array_values(array_filter(array_map('trim', $line['serials'] ?? []))) : null,
            ];
        }, array_values($this->validated('lines')));
    }
}
