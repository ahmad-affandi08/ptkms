<?php

namespace App\Domain\Sales\Http\Requests;

use App\Domain\Accounting\Support\Fx;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class QuotationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('penjualan.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $customer = (int) $this->input('customer_id');

        return [
            'customer_id' => ['required', Rule::in(Customer::visibleTo($this->user())->pluck('id')->all())],
            'contact_id' => ['nullable', Rule::exists('customer_contacts', 'id')->where('customer_id', $customer)],
            'subject' => ['nullable', 'string', 'max:200'],
            'opportunity_id' => ['nullable', Rule::in(Opportunity::visibleTo($this->user())->where('customer_id', $customer)->pluck('id')->all())],
            'quote_date' => ['required', 'date'],
            'currency' => ['nullable', Rule::exists('currencies', 'code')->where('is_active', true)],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'valid_until' => ['required', 'date', 'after_or_equal:quote_date'],
            'terms' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'lines' => ['required', 'array', 'min:1', 'max:200'],
            'lines.*.item_id' => ['nullable', 'integer', 'exists:items,id'],
            'lines.*.description' => ['required', 'string', 'max:255'],
            'lines.*.qty' => ['required', 'numeric', 'min:0.01', 'max:9999999999'],
            'lines.*.unit' => ['required', 'string', 'max:16'],
            'lines.*.unit_price' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.discount_pct' => ['nullable', 'numeric', 'between:0,100'],
            'lines.*.tax_rate' => ['nullable', 'numeric', 'between:0,100'],
        ];
    }

    /**
     * Mata uang dan kurs penawaran: kurs diisi pengguna atau diambil dari kurs tanggal penawaran.
     *
     * @return array<string, mixed>
     */
    public function validated($key = null, $default = null): mixed
    {
        $data = parent::validated();
        $currency = (string) ($data['currency'] ?? '') ?: Fx::BASE;
        $data['currency'] = $currency;
        $data['exchange_rate'] = Fx::resolve($currency, CarbonImmutable::parse($data['quote_date'] ?? $data['order_date']), $data['exchange_rate'] ?? null);

        return $key === null ? $data : data_get($data, $key, $default);
    }

    public function attributes(): array
    {
        return ['currency' => 'mata uang', 'exchange_rate' => 'kurs', 'lines' => 'baris', 'lines.*.description' => 'deskripsi', 'lines.*.qty' => 'jumlah', 'lines.*.unit' => 'satuan', 'lines.*.unit_price' => 'harga satuan', 'lines.*.discount_pct' => 'diskon', 'lines.*.tax_rate' => 'PPN'];
    }
}
