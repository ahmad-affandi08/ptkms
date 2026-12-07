<?php

namespace App\Domain\FieldService\Http\Requests;

use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\Sales\Models\Customer;
use App\Support\Provinces;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class PartnerLocationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('servis.kelola');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        $location = $this->route('partner_location');

        return [
            'province_code' => ['required', Rule::in(array_keys(Provinces::ALL))],
            // Satu nama rumah sakit hanya sekali per provinsi.
            'hospital_name' => ['required', 'string', 'max:150', Rule::unique(PartnerLocation::class)
                ->where('province_code', $this->input('province_code'))->ignore($location instanceof PartnerLocation ? $location->id : null)],
            'customer_id' => Customer::linkRules(),
            'address' => ['required', 'string', 'max:255'],
            'maintenance_count' => ['required', 'integer', 'min:0', 'max:1000000'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['province_code' => 'provinsi', 'hospital_name' => 'nama rumah sakit', 'address' => 'alamat', 'maintenance_count' => 'servis sebelum sistem', 'customer_id' => 'pelanggan'];
    }
}
