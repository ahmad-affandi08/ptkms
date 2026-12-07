<?php

namespace App\Domain\Site\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** Izin `konten.kelola` ditegakkan middleware rute. */
class CustomerWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'show_on_site' => ['boolean'],
            'site_url' => ['nullable', 'url', 'max:255'],
            'site_sort' => ['nullable', 'integer', 'min:0', 'max:65535'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
            'remove_logo' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['show_on_site' => 'tampilkan', 'site_url' => 'website klien', 'site_sort' => 'urutan'];
    }
}
