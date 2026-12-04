<?php

namespace App\Domain\FieldService\Http\Requests;

use App\Domain\FieldService\Models\ServiceReport;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Membuat (admin servis) dan mengisi laporan servis. Bagian permintaan hanya diterima dari pengelola servis;
 * bagian hasil kerja dari siapa pun yang boleh mengisi. Kunci yang tidak ada di aturan dibuang oleh validated(),
 * sehingga teknisi tidak bisa mengubah data permintaan.
 */
class ServiceReportRequest extends FormRequest
{
    public function authorize(): bool
    {
        $user = $this->user();
        if (! $user?->canAny(['servis.kelola', 'servis.kerjakan'])) {
            return false;
        }

        // Memperbarui: laporan di luar cakupan 404, dan yang sudah Selesai terkunci (403) sebelum isiannya divalidasi.
        $id = $this->route('serviceReport');
        if ($this->isMethod('PUT') && is_numeric($id)) {
            return ServiceReport::query()->visibleTo($user)->findOrFail((int) $id)->status !== 'done';
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $text = fn (int $max = 120) => ['nullable', 'string', "max:{$max}"];
        $dateTime = ['nullable', 'date'];
        $time = ['nullable', 'date_format:H:i,H:i:s'];
        $signature = ['nullable', 'string', 'starts_with:data:image/png;base64,', 'max:300000'];

        $result = [
            'action_taken' => $text(5000),
            'details.device_rows' => ['nullable', 'array', 'max:20'],
            'details.device_rows.*.description' => $text(),
            'details.device_rows.*.serial_no' => $text(),
            'details.device_rows.*.sw_version' => $text(),
            'details.device_rows.*.location' => $text(),
            'details.device_rows.*.work_start' => $time,
            'details.device_rows.*.work_finish' => $time,
            'details.tools' => ['nullable', 'array', 'max:20'],
            'details.tools.*.code' => $text(),
            'details.tools.*.description' => $text(),
            'details.tools.*.usable_limit' => $text(),
            'details.spareparts' => ['nullable', 'array', 'max:50'],
            'details.spareparts.*.qty' => $text(20),
            'details.spareparts.*.part_no' => $text(),
            'details.spareparts.*.description' => ['required', 'string', 'max:255'],
            'details.spareparts.*.status' => ['nullable', Rule::in(['Implemented', 'Recommendation'])],
            'details.service_description' => $text(5000),
            'details.conclusion' => $text(5000),
            'details.recommendation' => $text(5000),
            'details.changed_note' => $text(5000),
            'details.travel_start' => $dateTime,
            'details.travel_finish' => $dateTime,
            'details.waiting_start' => $dateTime,
            'details.waiting_finish' => $dateTime,
            'details.return_start' => $dateTime,
            'details.return_finish' => $dateTime,
            'details.carried_by' => $text(),
            'details.approved_by' => $text(),
            'details.carried_date' => ['nullable', 'date'],
            'details.approved_date' => ['nullable', 'date'],
            'details.carried_signature' => $signature,
            'details.approved_signature' => $signature,
        ];

        if (! $this->user()?->canManageService()) {
            return $result;
        }

        $request = [
            'opened_at' => ['required', 'date'],
            'customer_name' => ['required', 'string', 'max:120'],
            'customer_phone' => $text(40),
            'customer_address' => $text(255),
            'device_name' => ['required', 'string', 'max:100'],
            'serial_number' => $text(100),
            'device_location' => $text(),
            'complaint' => ['required', 'string', 'max:5000'],
            'details.fse_name' => $text(),
            'details.notif_open' => ['nullable', 'date'],
            'details.customer_person' => $text(),
            'details.department' => $text(),
            'details.email' => ['nullable', 'email', 'max:255'],
            'details.equipment_status' => ['nullable', Rule::in(['Warranty', 'Contract service', 'Non Contract'])],
            'details.job_info' => ['nullable', 'array'],
            'details.job_info.*' => [Rule::in(array_keys(ServiceReport::JOB_TYPES))],
            'details.job_other_note' => $text(255),
        ];

        // Hanya saat membuat; penugasan dikerjakan setelah laporan tersimpan supaya tercatat dan teknisi diberi tahu.
        $this->isMethod('POST') && $request['assign_to'] = ['nullable', fn ($attr, $value, $fail) => User::technicians()->whereKey($value)->exists() || $fail('Teknisi tidak valid.')];

        return [...$request, ...$result];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'opened_at' => 'tanggal dispatch', 'customer_name' => 'pelanggan', 'customer_phone' => 'telepon', 'customer_address' => 'alamat',
            'device_name' => 'alat', 'serial_number' => 'serial number', 'device_location' => 'lokasi alat', 'complaint' => 'keluhan',
            'assign_to' => 'teknisi', 'action_taken' => 'tindakan', 'details.email' => 'email',
            'details.spareparts.*.description' => 'deskripsi sparepart',
        ];
    }
}
