<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class Holiday extends Model
{
    use Audited;

    public const TYPES = ['national' => 'Libur nasional', 'collective' => 'Cuti bersama', 'company' => 'Libur perusahaan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** @return array<string, string> tanggal (Y-m-d) => nama libur, untuk rentang tanggal */
    public static function between(CarbonInterface $from, CarbonInterface $to): array
    {
        return static::whereBetween('date', [$from->toDateString(), $to->toDateString()])->pluck('name', 'date')
            ->mapWithKeys(fn ($name, $date) => [Carbon::parse($date)->toDateString() => $name])->all();
    }
}
