<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** Pertanggungjawaban perjalanan dinas: hanya pemiliknya, setelah perjalanan selesai dan selama belum dikirim. Jumlah selisih dihitung di server. */
class SettlementRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trip = $this->route('business_trip');

        return $trip instanceof BusinessTrip && $this->user() !== null && $trip->canSettleBy($this->user());
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $trip = $this->route('business_trip');
        $dates = $trip instanceof BusinessTrip ? $trip->days()->get()->map(fn (BusinessTripDay $d) => $d->date->toDateString())->all() : [];
        $money = ['nullable', 'numeric', 'min:0', 'max:99999999'];

        return [
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'days' => ['required', 'array'],
            'days.*.date' => ['required', Rule::in($dates)],
            ...collect(BusinessTripDay::actualColumns())->mapWithKeys(fn (string $c) => ["days.*.$c" => $money])->all(),
            'days.*.act_other_label' => ['nullable', 'string', 'max:60'],
            'actual_hotel' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'actual_meal' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'settlement_note' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /** @return list<\Closure> */
    public function after(): array
    {
        return [function ($validator): void {
            foreach ((array) $this->input('days') as $i => $day) {
                if (is_array($day) && (float) ($day['act_other'] ?? 0) > 0 && blank($day['act_other_label'] ?? null)) {
                    $validator->errors()->add("days.$i.act_other_label", 'Tulis jenis biaya lain-lain (mis. materai).');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'actual_hotel' => 'biaya hotel', 'actual_meal' => 'uang makan', 'settlement_note' => 'catatan', 'days.*.act_other_label' => 'jenis biaya lain-lain',
            ...collect(BusinessTripDay::COSTS)->mapWithKeys(fn (string $label, string $c) => ['days.*.'.BusinessTripDay::actual($c) => 'biaya '.mb_strtolower($label)])->all(),
        ];
    }

    /**
     * Biaya per tanggal untuk BusinessTrip::saveSettlement.
     *
     * @return array<string, array<string, mixed>>
     */
    public function dayCosts(): array
    {
        $out = [];
        foreach ((array) $this->validated('days') as $day) {
            $out[(string) $day['date']] = $day;
        }

        return $out;
    }
}
