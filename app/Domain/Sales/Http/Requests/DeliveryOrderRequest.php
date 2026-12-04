<?php

namespace App\Domain\Sales\Http\Requests;

use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesOrderLine;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class DeliveryOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('pengiriman.kelola');
    }

    /** Pesanan surat jalan tidak bisa diganti setelah dibuat. */
    public function orderId(): int
    {
        return $this->route('delivery')
            ? (int) DeliveryOrder::whereKey($this->route('delivery'))->value('sales_order_id')
            : (int) $this->input('sales_order_id');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $order = $this->orderId();

        return [
            ...($this->route('delivery') ? [] : ['sales_order_id' => ['required', Rule::in(SalesOrder::visibleTo($this->user())->whereIn('status', ['confirmed', 'partial'])->pluck('id')->all())]]),
            'warehouse_id' => ['required', 'exists:warehouses,id'],
            'delivery_date' => ['required', 'date'],
            'carrier' => ['nullable', 'string', 'max:255'],
            'vehicle_no' => ['nullable', 'string', 'max:255'],
            'driver' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.sales_order_line_id' => ['required', Rule::exists('sales_order_lines', 'id')->where('sales_order_id', $order)],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'lines.*.batch_id' => ['nullable', 'exists:stock_batches,id'],
            'lines.*.serials' => ['nullable', 'array'],
            'lines.*.serials.*' => ['string', 'max:100'],
        ];
    }

    public function attributes(): array
    {
        return ['lines' => 'baris', 'lines.*.qty' => 'jumlah kirim', 'lines.*.serials' => 'nomor seri', 'lines.*.sales_order_line_id' => 'baris pesanan', 'warehouse_id' => 'gudang asal', 'delivery_date' => 'tanggal kirim'];
    }

    /**
     * Barang bernomor seri wajib mencantumkan nomor serinya.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            foreach ((array) $this->input('lines', []) as $i => $line) {
                $tracking = SalesOrderLine::with('item')->find((int) ($line['sales_order_line_id'] ?? 0))?->item?->tracking;
                $tracking === 'serial' && blank($line['serials'] ?? null) && $validator->errors()->add("lines.$i.serials", 'Nomor seri wajib diisi untuk barang ini.');
            }
        }];
    }
}
