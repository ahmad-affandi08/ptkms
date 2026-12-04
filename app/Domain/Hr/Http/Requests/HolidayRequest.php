<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\Holiday;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class HolidayRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sdm.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date', Rule::unique('holidays', 'date')->ignore($this->route('holiday'))],
            'name' => ['required', 'string', 'max:100'],
            'type' => ['required', Rule::in(array_keys(Holiday::TYPES))],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'tanggal', 'name' => 'nama hari libur', 'type' => 'jenis'];
    }
}
