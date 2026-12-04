<?php

namespace App\Domain\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AccountImportRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['list' => ['required', 'string', 'max:100000']];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['list' => 'daftar akun'];
    }
}
