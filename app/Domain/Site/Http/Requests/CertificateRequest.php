<?php

namespace App\Domain\Site\Http\Requests;

class CertificateRequest extends ContentRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            ...$this->localized('title', true),
            'number' => ['nullable', 'string', 'max:120'],
            'issuer' => ['nullable', 'string', 'max:200'],
            'valid_until' => ['nullable', 'date'],
            'file' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'remove_file' => ['nullable', 'boolean'],
            'is_published' => ['sometimes', 'boolean'],
        ];
    }
}
