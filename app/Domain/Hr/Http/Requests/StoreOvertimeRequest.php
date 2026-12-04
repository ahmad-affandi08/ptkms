<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Staff;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Validator;

class StoreOvertimeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) Staff::of($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'date' => ['required', 'date'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['date' => 'tanggal lembur', 'start_time' => 'jam mulai', 'end_time' => 'jam selesai', 'reason' => 'pekerjaan yang dilakukan'];
    }

    /** @return list<callable(Validator): void> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $problem = OvertimeRequest::problem(Staff::of($this->user()) ?? abort(403), Carbon::parse($this->input('date')), $this->input('start_time'), $this->input('end_time'));
            $problem && $validator->errors()->add('end_time', $problem);
        }];
    }
}
