<?php

namespace App\Domain\Hr\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class LeaveTypeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('sdm.pengaturan');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $type = $this->route('leave_type');

        return [
            'name' => ['required', 'string', 'max:80', Rule::unique('leave_types', 'name')->ignore($type)],
            'code' => ['required', 'string', 'max:24', Rule::unique('leave_types', 'code')->ignore($type)],
            'is_paid' => ['boolean'],
            'uses_balance' => ['boolean'],
            'max_days' => ['nullable', 'numeric', 'min:0.5', 'max:999'],
            'attachment_after_days' => ['nullable', 'integer', 'min:0'],
            'counts_calendar_days' => ['boolean'],
            'gender' => ['nullable', Rule::in(['L', 'P'])],
            'basis' => ['nullable', 'string', 'max:255'],
            'is_active' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['name' => 'nama', 'code' => 'kode', 'max_days' => 'batas hari', 'attachment_after_days' => 'batas lampiran', 'basis' => 'dasar aturan'];
    }
}
