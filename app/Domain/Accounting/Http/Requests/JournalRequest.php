<?php

namespace App\Domain\Accounting\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Jurnal manual. Keseimbangan dan akun aktif diperiksa Journal::record (DomainException jadi notifikasi galat). */
class JournalRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'description' => ['required', 'string', 'max:200'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'tanggal', 'description' => 'keterangan', 'lines' => 'baris jurnal', 'lines.*.account_id' => 'akun', 'lines.*.debit' => 'debit', 'lines.*.credit' => 'kredit', 'lines.*.memo' => 'catatan'];
    }
}
