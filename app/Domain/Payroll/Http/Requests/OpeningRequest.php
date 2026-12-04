<?php

namespace App\Domain\Payroll\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class OpeningRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('gaji.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'min:2020', 'max:2100'],
            'months' => ['required', 'integer', 'min:0', 'max:11'],
            'gross' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'deductions' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
            'pph21' => ['required', 'numeric', 'min:0', 'max:99999999999999'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['year' => 'tahun', 'months' => 'jumlah bulan', 'gross' => 'penghasilan bruto', 'deductions' => 'iuran JHT dan JP', 'pph21' => 'PPh 21'];
    }
}
