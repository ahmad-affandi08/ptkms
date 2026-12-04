<?php

namespace App\Domain\Accounting\Http\Requests;

use App\Domain\Accounting\Models\Account;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class AccountRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'code' => ['required', 'string', 'max:16', 'regex:/^[0-9A-Za-z.\-]+$/', Rule::unique('accounts', 'code')->ignore($this->route('account'))],
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(Account::TYPES))],
            'is_bank' => ['boolean'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['code' => 'kode', 'name' => 'nama akun', 'type' => 'jenis'];
    }
}
