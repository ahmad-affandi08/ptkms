<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Support\Staff;
use Illuminate\Foundation\Http\FormRequest;

class ClockRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) Staff::of($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        // Lokasi dan selfie yang kurang diperiksa Clock (pesan galat bisnis), bukan di sini.
        return [
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'photo' => ['nullable', 'image', 'max:15360'],
            'note' => ['nullable', 'string', 'max:200'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['photo' => 'foto selfie', 'note' => 'catatan'];
    }
}
