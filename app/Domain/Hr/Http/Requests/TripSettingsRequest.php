<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\BusinessTrip;
use Illuminate\Foundation\Http\FormRequest;

class TripSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sdm.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'meal_rate' => ['required', 'integer', 'between:0,1000000'],
            'hotel_cap' => ['required', 'integer', 'between:0,10000000'],
            'final_approver_id' => ['nullable', 'integer', fn (string $a, mixed $v, \Closure $fail) => $v === null || BusinessTrip::approverOptions()->whereKey((int) $v)->exists() || $fail('Pilih akun yang berhak menyetujui perjalanan dinas.')],
            'back_days' => ['required', 'integer', 'between:0,60'],
            'max_days' => ['required', 'integer', 'between:1,90'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['meal_rate' => 'uang makan per hari', 'hotel_cap' => 'batas tarif hotel', 'final_approver_id' => 'atasan akhir', 'back_days' => 'batas pengajuan susulan', 'max_days' => 'lama perjalanan maksimal'];
    }
}
