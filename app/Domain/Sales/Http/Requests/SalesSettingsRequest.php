<?php

namespace App\Domain\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class SalesSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('penjualan.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'discount_sales_max' => ['required', 'numeric', 'between:0,100'],
            'discount_manager_max' => ['required', 'numeric', 'between:0,100', 'gte:discount_sales_max'],
            'ppn_rate' => ['required', 'numeric', 'between:0,100'],
            'quote_valid_days' => ['required', 'integer', 'between:1,365'],
            'expiry_alert_days' => ['required', 'integer', 'between:7,365'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'payment_info' => ['nullable', 'string', 'max:2000'],
        ];
    }

    public function attributes(): array
    {
        return [
            'discount_sales_max' => 'diskon tertinggi tanpa persetujuan', 'discount_manager_max' => 'diskon tertinggi manajer', 'ppn_rate' => 'PPN bawaan',
            'quote_valid_days' => 'masa berlaku penawaran', 'expiry_alert_days' => 'peringatan kedaluwarsa',
        ];
    }
}
