<?php

namespace App\Domain\Purchasing\Http\Requests;

use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\InvoicePayment;
use App\Support\Money;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class SupplierPaymentRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'supplier_id' => ['required', 'exists:suppliers,id'],
            'paid_on' => ['required', 'date'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
            'method' => ['required', Rule::in(array_keys(InvoicePayment::METHODS))],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
            'reference' => ['nullable', 'string', 'max:255'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.supplier_bill_id' => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['required', 'numeric', 'min:0.01', 'max:9999999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'supplier_id' => 'pemasok', 'paid_on' => 'tanggal bayar', 'exchange_rate' => 'kurs pembayaran', 'method' => 'cara bayar', 'account_id' => 'akun kas/bank', 'allocations' => 'tagihan yang dibayar',
            'allocations.*.supplier_bill_id' => 'tagihan', 'allocations.*.amount' => 'jumlah',
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            // Hanya tagihan terbuka milik pemasok yang dipilih, dan jumlah tidak melebihi sisanya (persetujuan memeriksa ulang).
            $bills = SupplierBill::open()->where('supplier_id', $this->input('supplier_id'))->whereKey(array_column((array) $this->input('allocations'), 'supplier_bill_id'))->get()->keyBy('id');
            $bills->pluck('currency')->unique()->count() > 1 && $validator->errors()->add('allocations', 'Tagihan yang dibayar dalam satu pembayaran harus dalam mata uang yang sama.');
            foreach ((array) $this->input('allocations') as $i => $row) {
                $bill = $bills[(int) $row['supplier_bill_id']] ?? null;
                if (! $bill) {
                    $validator->errors()->add("allocations.$i.supplier_bill_id", 'Tagihan tidak terbuka atau bukan milik pemasok ini.');
                } elseif ((float) $row['amount'] - $bill->outstanding() > 0.005) {
                    $validator->errors()->add("allocations.$i.amount", 'Melebihi sisa tagihan ('.Money::in($bill->outstanding(), $bill->currency).').');
                }
            }
        }];
    }
}
