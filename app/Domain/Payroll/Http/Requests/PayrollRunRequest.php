<?php

namespace App\Domain\Payroll\Http\Requests;

use App\Domain\Payroll\Models\PayrollRun;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;

/** Membuat periode gaji: tahun dan bulan, satu periode per bulan. */
class PayrollRunRequest extends FormRequest
{
    public const MONTHS = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'year' => ['required', 'integer', 'between:2000,2100'],
            'month' => ['required', 'integer', 'between:1,12'],
            'title' => ['nullable', 'string', 'max:120'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['year' => 'tahun', 'month' => 'bulan', 'title' => 'judul'];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            if (PayrollRun::where('year', (int) $this->input('year'))->where('month', (int) $this->input('month'))->exists()) {
                $validator->errors()->add('month', 'Periode '.self::MONTHS[(int) $this->input('month')].' '.(int) $this->input('year').' sudah ada.');
            }
        }];
    }
}
