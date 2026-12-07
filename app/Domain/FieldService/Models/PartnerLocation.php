<?php

namespace App\Domain\FieldService\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\LinksCustomer;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Model;

class PartnerLocation extends Model
{
    use Audited;
    use LinksCustomer;

    public const CUSTOMER_NAME_FIELD = 'hospital_name';

    protected $guarded = [];

    protected static function booted(): void
    {
        // Nama provinsi selalu mengikuti kodenya, supaya tidak ada dua ejaan untuk provinsi yang sama.
        static::saving(fn (self $location) => $location->province_name = Provinces::name($location->province_code) ?? $location->province_name);
    }
}
