<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\WorkLocation;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sdm.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'latitude' => ['required', 'numeric', 'between:-11.5,6.5'],
            'longitude' => ['required', 'numeric', 'between:94,142'],
            'radius_m' => ['required', 'integer', 'between:20,5000'],
            'timezone' => ['required', Rule::in(array_keys(WorkLocation::TIMEZONES))],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama lokasi', 'address' => 'alamat', 'latitude' => 'lintang', 'longitude' => 'bujur', 'radius_m' => 'radius absen', 'timezone' => 'zona waktu'];
    }
}
