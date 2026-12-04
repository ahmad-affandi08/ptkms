<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\WorkSchedule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class WorkScheduleRequest extends FormRequest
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
            'work_days' => ['required', 'array', 'min:1'],
            'work_days.*' => ['integer', Rule::in(array_keys(WorkSchedule::DAYS))],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i', 'after:start_time'],
            'break_minutes' => ['required', 'integer', 'between:0,240'],
            'late_tolerance_minutes' => ['required', 'integer', 'between:0,120'],
            'is_default' => ['boolean'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'name' => 'nama jadwal', 'work_days' => 'hari kerja', 'start_time' => 'jam masuk', 'end_time' => 'jam pulang',
            'break_minutes' => 'istirahat', 'late_tolerance_minutes' => 'toleransi terlambat',
        ];
    }

    /** @return array<string, mixed> */
    public function scheduleData(): array
    {
        $data = $this->validated();
        $days = array_unique(array_map('intval', $data['work_days']));
        sort($days);
        $data['work_days'] = $days;

        return $data;
    }
}
