<?php

namespace App\Domain\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FinanceVoucherRequest extends FormRequest
{
    /** Jenis file QR/tanda tangan yang diterima. */
    public const QR_TYPES = ['image/jpeg', 'image/png', 'image/webp', 'application/pdf'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'voucher_no' => ['nullable', 'string', 'max:64', Rule::unique('finance_vouchers', 'voucher_no')->ignore($this->route('voucher'))],
            'voucher_date' => ['required', 'date'],
            'pay_to' => ['required', 'string', 'max:160'],
            'bank_name' => ['nullable', 'string', 'max:120'],
            'amount_in_words' => ['nullable', 'string', 'max:255'],
            'note' => ['nullable', 'string', 'max:2000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.acc_no' => ['required', 'string', 'max:32'],
            'items.*.account_name' => ['required', 'string', 'max:160'],
            'items.*.description' => ['nullable', 'string', 'max:255'],
            'items.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999'],
            'processed' => ['nullable', 'file', 'mimetypes:'.implode(',', self::QR_TYPES), 'max:4096'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'voucher_no' => 'no. voucher', 'voucher_date' => 'tanggal', 'pay_to' => 'dibayarkan kepada', 'bank_name' => 'bank', 'amount_in_words' => 'terbilang', 'note' => 'catatan',
            'items' => 'rincian', 'items.*.acc_no' => 'acc no', 'items.*.account_name' => 'account name', 'items.*.description' => 'description', 'items.*.amount' => 'amount', 'processed' => 'QR maker',
        ];
    }
}
