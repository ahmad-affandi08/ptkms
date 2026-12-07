<?php

namespace App\Domain\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FixedAssetDisposeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'disposed_on' => ['required', 'date'],
            'proceeds' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['disposed_on' => 'tanggal pelepasan', 'proceeds' => 'hasil pelepasan', 'account_id' => 'akun kas/bank'];
    }
}
