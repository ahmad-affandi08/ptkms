<?php

namespace App\Domain\Purchasing\Http\Requests;

use App\Domain\Purchasing\Models\Supplier;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class SupplierRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $current = $this->route('supplier');
        $ignore = $current instanceof Supplier ? $current->id : null;

        return [
            'name' => ['required', 'string', 'max:200', fn (string $attribute, mixed $value, Closure $fail) => Supplier::nameTaken((string) $value, $ignore) && $fail('Pemasok dengan nama ini sudah terdaftar.')],
            'npwp' => ['nullable', 'string', 'max:40'],
            'payment_terms_days' => ['required', 'integer', 'min:0', 'max:365'],
            'contact_person' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:40'],
            'email' => ['nullable', 'email', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'bank_name' => ['nullable', 'string', 'max:255'],
            'bank_account' => ['nullable', 'string', 'max:100'],
            'bank_holder' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama pemasok', 'payment_terms_days' => 'termin pembayaran', 'contact_person' => 'kontak', 'phone' => 'telepon', 'city' => 'kota', 'address' => 'alamat', 'bank_account' => 'no. rekening', 'bank_holder' => 'atas nama'];
    }
}
