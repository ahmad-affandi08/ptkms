<?php

namespace App\Domain\FieldService\Http\Requests;

use App\Domain\FieldService\Models\Partner;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartnerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('konten.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(array_keys(Partner::TYPES))],
            'name' => ['required', 'string', 'max:255'],
            'url' => ['nullable', 'url', 'max:255'],
            'is_published' => ['boolean'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['type' => 'jenis', 'name' => 'nama', 'url' => 'website', 'is_published' => 'tampilkan', 'sort' => 'urutan'];
    }
}
