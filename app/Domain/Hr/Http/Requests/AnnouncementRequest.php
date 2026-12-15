<?php

namespace App\Domain\Hr\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class AnnouncementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('pengumuman.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'title' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:5000'],
            'pinned' => ['boolean'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:today'],
            'notify' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['title' => 'judul', 'body' => 'isi pengumuman', 'expires_on' => 'tanggal berakhir'];
    }
}
