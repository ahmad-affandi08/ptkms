<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property list<int>|null $work_days
 */
class WorkSchedule extends Model
{
    use Audited;

    public const DAYS = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['work_days' => 'array', 'is_default' => 'boolean'];
    }

    protected static function booted(): void
    {
        // Hanya satu jadwal bawaan.
        static::saved(fn (self $s) => $s->is_default && static::whereKeyNot($s->id)->where('is_default', true)->update(['is_default' => false]));
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first() ?? static::first();
    }

    public function isWorkDay(CarbonInterface $date): bool
    {
        return in_array($date->dayOfWeekIso, array_map('intval', $this->work_days ?? []), true);
    }

    /** Jam kerja bersih per hari (tanpa istirahat). */
    public function dailyMinutes(): int
    {
        return max(0, (int) (Carbon::parse($this->start_time)->diffInMinutes(Carbon::parse($this->end_time))) - $this->break_minutes);
    }
}
