<?php

namespace App\Domain\Site\Http\Requests;

use App\Domain\Site\Models\Inquiry;
use Illuminate\Validation\Rule;

/** Isi pesan dari pengunjung hanya dibaca; admin mengubah status dan catatan internal. */
class InquiryRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'status' => ['required', Rule::in(array_keys(Inquiry::STATUSES))],
            'notes' => ['nullable', 'string', 'max:5000'],
        ];
    }
}
