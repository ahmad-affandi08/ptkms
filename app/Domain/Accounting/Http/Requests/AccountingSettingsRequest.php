<?php

namespace App\Domain\Accounting\Http\Requests;

use App\Domain\Accounting\Support\AccountingSettings;
use Illuminate\Foundation\Http\FormRequest;

class AccountingSettingsRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['start_date' => ['nullable', 'date'], 'locked_until' => ['nullable', 'date']];
        foreach (array_keys(AccountingSettings::ACCOUNTS) as $key) {
            $rules[$key] = ['required', 'string', 'exists:accounts,code'];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['start_date' => 'tanggal mulai', 'locked_until' => 'tanggal tutup buku', ...array_map(fn ($a) => mb_strtolower($a[1]), AccountingSettings::ACCOUNTS)];
    }
}
