<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\Employee;
use App\Domain\System\Support\Accounts;
use App\Models\User;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Data karyawan. Data sensitif hanya diterima dari pemegang izin karyawan.data-sensitif; selebihnya diabaikan. */
class EmployeeRequest extends FormRequest
{
    /** Kolom angka: tanda baca boleh diketik, yang dihitung dan disimpan hanya angkanya. [min, max, label] */
    private const DIGITS = [
        'nik' => [16, null, 'NIK (KTP)'], 'npwp' => [15, 16, 'NPWP'], 'bpjs_kesehatan_no' => [10, 13, 'No. BPJS Kesehatan'],
        'bpjs_ketenagakerjaan_no' => [10, 13, 'No. BPJS Ketenagakerjaan'], 'bank_account_no' => [6, 20, 'No. rekening'],
    ];

    public function authorize(): bool
    {
        return (bool) $this->user()?->can('karyawan.kelola');
    }

    protected function prepareForValidation(): void
    {
        $clean = [];
        foreach (array_keys(self::DIGITS) as $field) {
            $value = $this->input($field);
            if (is_string($value) && trim($value) !== '') {
                $clean[$field] = preg_replace('/\D/', '', $value) ?: $value; // tanpa angka sama sekali: biarkan agar ditolak
            }
        }
        $clean && $this->merge($clean);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $employee = $this->route('employee');
        $employee = $employee instanceof Employee ? $employee : null;
        $max255 = ['nullable', 'string', 'max:255'];
        $rules = [
            'full_name' => ['required', 'string', 'max:150'],
            'gender' => ['required', Rule::in(['L', 'P'])],
            'religion' => ['nullable', Rule::in(Employee::RELIGIONS)],
            'birth_place' => $max255,
            'birth_date' => ['nullable', 'date', 'before_or_equal:'.now()->subYears(15)->toDateString()],
            'marital_status' => ['nullable', Rule::in(array_keys(Employee::MARITAL))],
            'dependents' => ['nullable', 'integer', 'between:0,3'],
            'phone' => ['nullable', 'string', 'max:32'],
            'personal_email' => ['nullable', 'email', 'max:255'],
            'address' => ['nullable', 'string', 'max:2000'],
            'emergency_name' => $max255,
            'emergency_relation' => $max255,
            'emergency_phone' => ['nullable', 'string', 'max:32'],
            'employee_no' => ['nullable', 'string', 'max:32', Rule::unique('employees', 'employee_no')->ignore($employee)],
            'user_id' => [
                'nullable', 'integer', 'exists:users,id', Rule::unique('employees', 'user_id')->ignore($employee),
                // Menautkan akun yang hak aksesnya melebihi milik pengubah (mis. Direktur) membuka jalan menonaktifkannya lewat offboard.
                function (string $attribute, mixed $value, Closure $fail) use ($employee): void {
                    $account = (int) $value === $employee?->user_id ? null : User::find((int) $value);
                    if ($account && ! Accounts::offboardable($this->user() ?? abort(403), $account)) {
                        $fail('Akun pengelola tertinggi (Direktur atau pengelola pengguna) tidak bisa ditautkan oleh SDM.');
                    }
                },
            ],
            'department_id' => ['nullable', 'integer', 'exists:departments,id'],
            'job_title' => $max255,
            'manager_id' => ['nullable', 'integer', 'exists:employees,id', Rule::notIn([$employee?->id])],
            'employment_status' => ['required', Rule::in(array_keys(Employee::EMPLOYMENT))],
            'join_date' => ['nullable', 'date'],
            'contract_end_date' => ['nullable', 'date'],
            'work_schedule_id' => ['nullable', 'integer', 'exists:work_schedules,id'],
            'work_location_id' => [Rule::requiredIf(fn () => $this->input('attendance_mode') === 'office'), 'nullable', 'integer', 'exists:work_locations,id'],
            'attendance_mode' => ['required', Rule::in(array_keys(Employee::ATTENDANCE_MODES))],
            'status' => ['required', Rule::in(array_keys(Employee::STATUSES))],
            'end_date' => ['nullable', 'date'],
            'end_reason' => $max255,
            'notes' => ['nullable', 'string', 'max:5000'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'remove_photo' => ['nullable', 'boolean'],
            'documents' => ['nullable', 'array', 'max:20'],
            'documents.*' => ['file', 'max:8192', 'mimes:pdf,jpg,jpeg,png,webp,doc,docx'],
        ];

        if ($this->user()?->can('karyawan.data-sensitif')) {
            foreach (self::DIGITS as $field => [$min, $max, $label]) {
                $rules[$field] = ['nullable', function (string $attribute, mixed $value, Closure $fail) use ($min, $max, $label) {
                    $length = strlen((string) $value);
                    ($length < $min || $length > ($max ?? $min)) && $fail($label.' harus '.($max ? "{$min}–{$max}" : $min).' digit.');
                }];
            }
            $rules += ['bank_name' => $max255, 'bank_account_name' => $max255];
        }

        return $rules;
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'full_name' => 'nama lengkap', 'gender' => 'jenis kelamin', 'birth_date' => 'tanggal lahir', 'employee_no' => 'NIK karyawan', 'user_id' => 'akun login',
            'employment_status' => 'status kepegawaian', 'work_location_id' => 'lokasi kerja', 'attendance_mode' => 'tipe absen', 'documents.*' => 'berkas',
            'personal_email' => 'email pribadi', 'manager_id' => 'atasan',
        ];
    }

    /**
     * Berkas diunggah lewat media library, bukan kolom karyawan.
     *
     * @return array<string, mixed>
     */
    public function employeeData(): array
    {
        $data = collect($this->validated())->except(['documents', 'photo', 'remove_photo'])->all();
        $data['dependents'] = (int) ($data['dependents'] ?? 0);
        blank($data['employee_no'] ?? null) && $data = collect($data)->except('employee_no')->all(); // kosong: nomor dibuat otomatis / dipertahankan

        return $data;
    }
}
