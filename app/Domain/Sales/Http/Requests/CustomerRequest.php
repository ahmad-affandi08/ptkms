<?php

namespace App\Domain\Sales\Http\Requests;

use App\Domain\Sales\Models\Customer;
use App\Models\User;
use App\Support\Provinces;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CustomerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('pelanggan.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $ignore = $this->route('customer') ? (int) $this->route('customer') : null;

        return [
            'name' => ['required', 'string', 'max:160', self::uniqueName($ignore)],
            'type' => ['required', Rule::in(array_keys(Customer::TYPES))],
            'status' => ['required', Rule::in(array_keys(Customer::STATUSES))],
            'address' => ['nullable', 'string', 'max:255'],
            'city' => ['nullable', 'string', 'max:255'],
            'province_code' => ['nullable', Rule::in(array_keys(Provinces::ALL))],
            'phone' => ['nullable', 'string', 'max:32'],
            'email' => ['nullable', 'email', 'max:255'],
            'npwp' => ['nullable', 'string', 'max:24'],
            'payment_terms_days' => ['required', 'integer', 'between:0,365'],
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'owner_id' => ['nullable', Rule::in(User::permission('penjualan.kelola')->where('is_active', true)->pluck('id')->push($this->existingOwner())->filter()->all())],
            'billing_address' => ['nullable', 'string', 'max:2000'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** Dicek ke semua sales supaya satu rumah sakit tidak didata dua kali; pemiliknya disebut agar bisa berkoordinasi. */
    public static function uniqueName(?int $ignore = null): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail) use ($ignore) {
            if (Customer::nameTaken((string) $value, $ignore)) {
                $owner = Customer::where('name_key', Customer::key((string) $value))->with('owner')->first()?->owner?->name;
                $fail('Pelanggan dengan nama serupa sudah terdaftar'.($owner ? " atas nama $owner" : '').'. Hubungi pemiliknya atau admin operasional.');
            }
        };
    }

    private function existingOwner(): ?int
    {
        return $this->route('customer') ? Customer::whereKey($this->route('customer'))->value('owner_id') : null;
    }
}
