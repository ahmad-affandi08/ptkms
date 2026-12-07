<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\Staff;
use App\Support\Biz;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Karyawan mengajukan untuk dirinya; SDM (absensi.kelola) boleh atas nama karyawan lain dan tanpa batas hari. */
class StoreAttendanceCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) ($this->user()?->can('absensi.kelola') || Staff::of($this->user()));
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $hr = $this->user()?->can('absensi.kelola');
        $window = (int) HrSettings::get('correction_window_days');

        return [
            'employee_id' => $hr
                ? [Rule::requiredIf(! Staff::of($this->user())), 'nullable', Rule::exists('employees', 'id')->where('status', 'active')]
                : ['prohibited'],
            'date' => ['required', 'date', 'before_or_equal:'.Biz::today()->toDateString(), ...($hr ? [] : ['after_or_equal:'.Biz::today()->subDays($window)->toDateString()])],
            'reason' => ['required', 'string', 'max:200'],
            'clock_in' => ['nullable', 'required_without:clock_out', 'date_format:H:i'],
            'clock_out' => ['nullable', 'required_without:clock_in', 'date_format:H:i', 'after:clock_in'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['employee_id' => 'karyawan', 'date' => 'tanggal', 'reason' => 'alasan', 'clock_in' => 'jam masuk', 'clock_out' => 'jam pulang'];
    }

    public function messages(): array
    {
        return ['date.after_or_equal' => 'Koreksi paling lama '.(int) HrSettings::get('correction_window_days').' hari setelah kejadian.'];
    }

    public function target(): Employee
    {
        return $this->filled('employee_id') && $this->user()?->can('absensi.kelola')
            ? Employee::whereKey($this->input('employee_id'))->firstOrFail() : (Staff::of($this->user()) ?? abort(403));
    }
}
