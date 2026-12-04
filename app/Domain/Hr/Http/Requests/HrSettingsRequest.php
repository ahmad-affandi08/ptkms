<?php

namespace App\Domain\Hr\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class HrSettingsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sdm.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'annual_days' => ['required', 'integer', 'between:12,30'],
            'leave_expiry_months' => ['required', 'integer', 'between:0,60'],
            'require_selfie' => ['boolean'],
            'max_accuracy_m' => ['required', 'integer', 'between:20,1000'],
            'attendance_start' => ['nullable', 'date'],
            'correction_window_days' => ['required', 'integer', 'between:1,90'],
            'overtime_back_days' => ['required', 'integer', 'between:0,31'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'annual_days' => 'hak cuti per tahun', 'leave_expiry_months' => 'masa hangus hak cuti', 'max_accuracy_m' => 'akurasi GPS',
            'attendance_start' => 'tanggal mulai wajib absen', 'correction_window_days' => 'batas koreksi absen', 'overtime_back_days' => 'batas pengajuan lembur',
        ];
    }

    public function messages(): array
    {
        return ['annual_days.between' => 'Hak cuti tahunan paling sedikit 12 hari kerja (UU 13/2003 Pasal 79).'];
    }
}
