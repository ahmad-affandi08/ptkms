<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Support\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Pengajuan cuti oleh karyawan aktif untuk dirinya sendiri; aturan cuti (saldo, tumpang tindih, hak per peristiwa) diperiksa di model. */
class StoreLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) Staff::of($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = LeaveType::whereKey($this->input('leave_type_id'))->first();
        $employee = Staff::of($this->user());
        $needsFile = $type?->attachment_after_days !== null && $employee && $this->filled(['start_date', 'end_date']) && strtotime((string) $this->input('end_date')) >= strtotime((string) $this->input('start_date'))
            && LeaveRequest::countDays($employee, $type, Carbon::parse($this->input('start_date')), Carbon::parse($this->input('end_date')), null) > $type->attachment_after_days;

        return [
            'leave_type_id' => ['required', Rule::exists('leave_types', 'id')->where('is_active', true)],
            'start_date' => ['required', 'date'],
            'end_date' => ['required', 'date', 'after_or_equal:start_date'],
            'half_day' => ['nullable', Rule::in(['am', 'pm'])],
            'reason' => ['nullable', 'string', 'max:255'],
            'contact_phone' => ['nullable', 'string', 'max:32'],
            'attachments' => [$needsFile ? 'required' : 'nullable', 'array', 'max:3'],
            'attachments.*' => ['file', 'max:5120', 'mimes:pdf,jpg,jpeg,png,webp'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['leave_type_id' => 'jenis', 'start_date' => 'tanggal mulai', 'end_date' => 'tanggal selesai', 'half_day' => 'setengah hari', 'attachments' => 'lampiran', 'attachments.*' => 'lampiran', 'contact_phone' => 'nomor yang bisa dihubungi'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $problem = LeaveRequest::problem(
                Staff::of($this->user()) ?? abort(403), LeaveType::whereKey($this->input('leave_type_id'))->firstOrFail(),
                Carbon::parse($this->input('start_date')), Carbon::parse($this->input('end_date')), $this->input('half_day') ?: null,
            );
            $problem && $validator->errors()->add('start_date', $problem);
        }];
    }
}
