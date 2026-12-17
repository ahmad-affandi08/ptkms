<?php

namespace App\Domain\Sales\Http\Requests;

use Illuminate\Support\Arr;

/** Pesanan tanpa penawaran (dari telepon atau PO pelanggan): pelanggan, mata uang, dan baris sama dengan penawaran. */
class SalesOrderRequest extends QuotationRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...Arr::except(parent::rules(), ['contact_id', 'subject', 'opportunity_id', 'quote_date', 'valid_until', 'terms']),
            'order_date' => ['required', 'date'],
            'customer_po_no' => ['nullable', 'string', 'max:255'],
            'customer_po_date' => ['nullable', 'date'],
            'delivery_address' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
