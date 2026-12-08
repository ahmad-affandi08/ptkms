<?php

namespace App\Domain\Purchasing\Http\Requests;

use App\Domain\Accounting\Support\Fx;
use App\Domain\Purchasing\Models\PurchaseOrderLine;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupplierBillRequest extends FormRequest
{
    private function bill(): ?SupplierBill
    {
        $bill = $this->route('supplier_bill');

        return $bill instanceof SupplierBill ? $bill : null;
    }

    /** Tagihan dari pesanan terkunci pada pemasok pesanannya. */
    private function supplierId(): mixed
    {
        $bill = $this->bill();

        return $bill?->purchase_order_id ? $bill->supplier_id : $this->input('supplier_id');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'supplier_invoice_no' => ['required', 'string', 'max:80', Rule::unique('supplier_bills', 'supplier_invoice_no')->where('supplier_id', $this->supplierId())->ignore($this->bill())],
            'tax_invoice_no' => ['nullable', 'string', 'max:255'],
            'bill_date' => ['required', 'date'],
            'currency' => ['nullable', Rule::exists('currencies', 'code')->where('is_active', true)],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'due_date' => ['nullable', 'date', 'after_or_equal:bill_date'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'lines' => ['required', 'array', 'min:1'],
            'lines.*.purchase_order_line_id' => ['nullable', 'integer'],
            'lines.*.account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_active', true)->whereIn('type', ['expense', 'cogs', 'asset'])],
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
            'supplier_id' => 'pemasok', 'supplier_invoice_no' => 'no. faktur pemasok', 'tax_invoice_no' => 'no. faktur pajak', 'bill_date' => 'tanggal faktur', 'currency' => 'mata uang', 'exchange_rate' => 'kurs', 'due_date' => 'jatuh tempo', 'lines' => 'rincian tagihan',
            'lines.*.account_id' => 'akun biaya', 'lines.*.description' => 'deskripsi', 'lines.*.qty' => 'jumlah', 'lines.*.unit' => 'satuan', 'lines.*.unit_price' => 'harga', 'lines.*.discount_pct' => 'diskon', 'lines.*.tax_rate' => 'PPN',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['supplier_invoice_no.unique' => 'Nomor faktur ini sudah dicatat untuk pemasok yang sama.'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // Baris dari pesanan hanya boleh menunjuk baris pesanan tagihan ini; tagihan langsung tidak punya baris pesanan.
            $allowed = ($orderId = $this->bill()?->purchase_order_id) ? PurchaseOrderLine::where('purchase_order_id', $orderId)->pluck('id')->all() : [];
            foreach ((array) $this->input('lines') as $i => $line) {
                filled($line['purchase_order_line_id'] ?? null) && ! in_array((int) $line['purchase_order_line_id'], $allowed, true) && $validator->errors()->add("lines.$i.purchase_order_line_id", 'Baris pesanan tidak valid.');
            }
        }];
    }

    /** @return array<string, mixed> */
    public function headerData(): array
    {
        $data = $this->safe()->only(['supplier_invoice_no', 'tax_invoice_no', 'bill_date', 'due_date', 'notes']);
        $data['supplier_id'] = $this->supplierId();
        // Tagihan dari pesanan memakai mata uang pesanannya; kursnya tetap kurs yang sudah ada kecuali diubah. Tagihan langsung memilih sendiri.
        $bill = $this->bill();
        $order = $bill?->order;
        $currency = $order ? $order->currency : (string) ($this->input('currency') ?: Fx::BASE);
        $override = $this->input('exchange_rate') ?? ($bill && $order ? $bill->exchange_rate : null);
        $data['currency'] = $currency;
        $data['exchange_rate'] = Fx::resolve($currency, CarbonImmutable::parse($data['bill_date']), $override);
        // Jatuh tempo kosong mengikuti termin pemasok.
        $data['due_date'] ??= now()->parse($data['bill_date'])->addDays((int) (Supplier::whereKey($data['supplier_id'])->value('payment_terms_days') ?? 30))->toDateString();

        return $data;
    }

    /** @return list<array<string, mixed>> */
    public function lines(): array
    {
        return array_map(fn (array $l) => [
            'purchase_order_line_id' => $l['purchase_order_line_id'] ?? null, 'account_id' => filled($l['purchase_order_line_id'] ?? null) ? null : ($l['account_id'] ?? null), 'description' => $l['description'],
            'qty' => $l['qty'], 'unit' => $l['unit'], 'unit_price' => $l['unit_price'], 'discount_pct' => $l['discount_pct'] ?? 0, 'tax_rate' => $l['tax_rate'] ?? 0,
        ], array_values($this->validated('lines')));
    }
}
