<?php

namespace App\Domain\Hr\Http\Requests;

use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\TripSettings;
use App\Domain\Sales\Models\SalesOrder;
use App\Support\Biz;
use Carbon\Carbon;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/** Pengajuan perjalanan dinas: hanya karyawan aktif untuk dirinya sendiri; yang ditolak atau draf boleh diubah pemiliknya. */
class BusinessTripRequest extends FormRequest
{
    public function authorize(): bool
    {
        $trip = $this->route('business_trip');

        return (bool) Staff::of($this->user()) && (! $trip instanceof BusinessTrip || $trip->canEditBy($this->user()));
    }

    protected function prepareForValidation(): void
    {
        // Kolom biaya yang dikosongkan berarti nol.
        $days = collect((array) $this->input('days'))->map(fn ($d) => is_array($d) ? [...$d, ...collect(array_keys(BusinessTripDay::COSTS))->mapWithKeys(fn (string $c) => [$c => ($d[$c] ?? '') === '' ? 0 : $d[$c]])->all()] : $d)->all();
        $this->merge(['days' => $days]);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $cost = ['numeric', 'min:0', 'max:99999999'];
        $submitting = $this->input('action') === 'submit';
        $back = (int) TripSettings::get('back_days');
        $max = (int) TripSettings::get('max_days');
        $transfer = $this->input('pay_method') === 'transfer';

        return [
            'action' => ['required', Rule::in(['draft', 'submit'])],
            'depart_on' => ['required', 'date', 'after_or_equal:'.Biz::today()->subDays($back)->toDateString()],
            'return_on' => ['required', 'date', 'after_or_equal:depart_on', fn (string $a, mixed $v, Closure $fail) => $this->tooLong($v, $max) && $fail("Perjalanan paling lama $max hari.")],
            'origin_city' => ['required', 'string', 'max:80'],
            'divisions' => ['required', 'array', 'min:1'],
            'divisions.*' => ['string', Rule::in(array_keys(BusinessTrip::DIVISIONS))],
            'division_other' => ['nullable', 'string', 'max:80', Rule::requiredIf(in_array('other', (array) $this->input('divisions'), true))],
            'types' => ['required', 'array', 'min:1'],
            'types.*' => ['integer', Rule::in(array_keys(BusinessTrip::TYPES))],
            'type_other' => ['nullable', 'string', 'max:120', Rule::requiredIf(in_array(9, array_map('intval', (array) $this->input('types')), true))],
            'sales_order_id' => ['nullable', 'integer', fn (string $a, mixed $v, Closure $fail) => SalesOrder::visibleTo($this->user())->whereKey((int) $v)->exists() || $fail('Pesanan penjualan tidak ditemukan.')],
            'so_number' => ['nullable', 'string', 'max:60'],
            'transport' => ['nullable', 'array'],
            'transport.*' => ['string', Rule::in(array_keys(BusinessTrip::TRANSPORTS))],
            'ticket_destination' => ['nullable', 'string', 'max:120'],
            'go_date' => ['nullable', 'date'],
            'go_time' => ['nullable', 'date_format:H:i'],
            'back_date' => ['nullable', 'date', 'after_or_equal:go_date'],
            'back_time' => ['nullable', 'date_format:H:i'],
            'baggage_kg' => ['nullable', 'integer', 'between:0,100'],
            'hotel_nights' => ['required', 'integer', 'between:0,60'],
            'hotel_rate' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'hotel_by_office' => ['boolean'],
            'hotel_note' => ['nullable', 'string', 'max:255'],
            'meal_days' => ['required', 'integer', 'between:0,'.$max],
            'meal_rate' => ['required', 'numeric', 'min:0', 'max:1000000'],
            'pay_method' => ['required', Rule::in(array_keys(BusinessTrip::PAY_METHODS))],
            'bank_name' => ['nullable', 'string', 'max:80', Rule::requiredIf($transfer)],
            'account_name' => ['nullable', 'string', 'max:120', Rule::requiredIf($transfer)],
            'account_no' => ['nullable', 'string', 'max:40', 'regex:/^[0-9\s.\-]+$/', Rule::requiredIf($transfer)],
            'notes' => ['nullable', 'string', 'max:2000'],
            'approver1_id' => [$submitting ? 'required' : 'nullable', 'integer', $this->approver()],
            'approver2_id' => ['nullable', 'integer', 'different:approver1_id', $this->approver()],
            'days' => ['required', 'array', 'min:1', 'max:'.$max],
            'days.*.date' => ['required', 'date', 'distinct', 'after_or_equal:depart_on', 'before_or_equal:return_on'],
            'days.*.city' => ['required', 'string', 'max:80'],
            'days.*.customer' => ['nullable', 'string', 'max:160'],
            'days.*.device' => ['nullable', 'string', 'max:160'],
            'days.*.purpose' => ['nullable', 'string', 'max:255'],
            ...collect(array_keys(BusinessTripDay::COSTS))->mapWithKeys(fn (string $c) => ["days.*.$c" => $cost])->all(),
            'days.*.other_label' => ['nullable', 'string', 'max:60'],
        ];
    }

    /**
     * Aturan yang bergantung pada beberapa isian sekaligus.
     *
     * @return list<Closure>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $types = array_map('intval', (array) $this->input('types'));
            if (array_intersect($types, BusinessTrip::SO_REQUIRED_TYPES) && blank($this->input('sales_order_id')) && blank($this->input('so_number'))) {
                $validator->errors()->add('so_number', 'Instalasi / training wajib mencantumkan Nomor SO.');
            }
            $cap = (float) TripSettings::get('hotel_cap');
            if ((int) $this->input('hotel_nights') > 0 && (float) $this->input('hotel_rate') > $cap && blank($this->input('hotel_note'))) {
                $validator->errors()->add('hotel_note', 'Tarif hotel melebihi batas wajar Rp '.number_format($cap, 0, ',', '.').' per malam; tulis alasannya.');
            }
            foreach ((array) $this->input('days') as $i => $day) {
                if (is_array($day) && (float) ($day['cost_other'] ?? 0) > 0 && blank($day['other_label'] ?? null)) {
                    $validator->errors()->add("days.$i.other_label", 'Tulis jenis biaya lain-lain (mis. materai).');
                }
            }
        }];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return [
            'depart_on' => 'tanggal berangkat', 'return_on' => 'tanggal pulang', 'origin_city' => 'kota asal', 'divisions' => 'divisi', 'types' => 'jenis perjalanan',
            'so_number' => 'nomor SO', 'ticket_destination' => 'bandara / stasiun tujuan', 'hotel_nights' => 'malam hotel', 'hotel_rate' => 'tarif hotel', 'hotel_note' => 'catatan hotel',
            'meal_days' => 'hari uang makan', 'meal_rate' => 'tarif uang makan', 'bank_name' => 'bank', 'account_name' => 'nama pemilik rekening', 'account_no' => 'nomor rekening',
            'approver1_id' => 'atasan', 'approver2_id' => 'atasan kedua', 'days' => 'rincian perjalanan', 'days.*.date' => 'tanggal', 'days.*.city' => 'kota tujuan',
            'days.*.other_label' => 'jenis biaya lain-lain',
            ...collect(BusinessTripDay::COSTS)->mapWithKeys(fn (string $label, string $col) => ["days.*.$col" => 'biaya '.mb_strtolower($label)])->all(),
        ];
    }

    public function messages(): array
    {
        return [
            'depart_on.after_or_equal' => 'Perjalanan hanya bisa diajukan paling lama '.(int) TripSettings::get('back_days').' hari setelah berangkat.',
            'days.*.date.distinct' => 'Satu tanggal hanya boleh muncul sekali.',
            'days.*.date.after_or_equal' => 'Tanggal harus di antara berangkat dan pulang.',
            'days.*.date.before_or_equal' => 'Tanggal harus di antara berangkat dan pulang.',
            'approver2_id.different' => 'Atasan kedua harus orang yang berbeda.',
        ];
    }

    /** Atasan harus pemegang izin menyetujui, aktif, dan bukan pengaju sendiri. */
    private function approver(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if ($value === null || $value === '') {
                return;
            }
            $ok = (int) $value !== $this->user()?->id && BusinessTrip::approverOptions()->whereKey((int) $value)->exists();
            $ok || $fail('Atasan yang dipilih tidak berhak menyetujui perjalanan dinas ini.');
        };
    }

    private function tooLong(mixed $return, int $max): bool
    {
        $from = $this->input('depart_on');

        return is_string($from) && is_string($return) && strtotime($from) && strtotime($return) && BusinessTrip::spanDays(new Carbon($from), new Carbon($return)) > $max;
    }

    /**
     * Kolom pengajuan siap disimpan (tanpa `action` dan `days`); rekening kosong bila tunai.
     *
     * @return array<string, mixed>
     */
    public function trip(): array
    {
        $data = collect($this->validated())->except(['action', 'days'])->all();
        $data['divisions'] = array_values((array) ($data['divisions'] ?? []));
        $data['types'] = array_map('intval', (array) ($data['types'] ?? []));
        $data['transport'] = array_values((array) ($data['transport'] ?? []));
        $data['hotel_by_office'] = (bool) ($data['hotel_by_office'] ?? false);
        ! in_array('other', $data['divisions'], true) && $data['division_other'] = null;
        ! in_array(9, $data['types'], true) && $data['type_other'] = null;
        if (($data['pay_method'] ?? '') === 'cash') {
            $data['bank_name'] = $data['account_name'] = $data['account_no'] = null;
        }

        return $data;
    }

    /** @return list<array<string, mixed>> */
    public function tripDays(): array
    {
        $rows = [];
        /** @var array<int, array<string, mixed>> $days */
        $days = $this->validated('days');
        usort($days, fn (array $a, array $b) => strcmp((string) $a['date'], (string) $b['date']));

        foreach ($days as $d) {
            $row = array_intersect_key($d, array_flip(['date', 'city', 'customer', 'device', 'purpose', ...array_keys(BusinessTripDay::COSTS)]));
            $row['other_label'] = (float) ($d['cost_other'] ?? 0) > 0 ? ($d['other_label'] ?? null) : null;
            $rows[] = $row;
        }

        return $rows;
    }
}
