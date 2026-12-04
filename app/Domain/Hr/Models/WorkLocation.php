<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;

class WorkLocation extends Model
{
    use Audited;

    public const TIMEZONES = ['Asia/Jakarta' => 'WIB (Asia/Jakarta)', 'Asia/Makassar' => 'WITA (Asia/Makassar)', 'Asia/Jayapura' => 'WIT (Asia/Jayapura)'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['latitude' => 'float', 'longitude' => 'float', 'is_active' => 'boolean'];
    }
}
