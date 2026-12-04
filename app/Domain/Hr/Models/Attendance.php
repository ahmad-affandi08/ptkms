<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property CarbonInterface $date
 * @property CarbonInterface|null $clock_in_at
 * @property CarbonInterface|null $clock_out_at
 */
class Attendance extends Model implements HasMedia
{
    use Audited, InteractsWithMedia;

    public const SOURCES = ['self' => 'Absen sendiri', 'correction' => 'Koreksi disetujui', 'manual' => 'Diisi SDM'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'clock_in_at' => 'datetime', 'clock_out_at' => 'datetime'];
    }

    public function registerMediaCollections(): void
    {
        foreach (['in_photo', 'out_photo'] as $collection) {
            $this->addMediaCollection($collection)->useDisk('local')->singleFile();
        }
    }

    /**
     * Baris yang boleh dilihat pengguna: semua bila punya izin penuh, selain itu dirinya dan bawahan (bila izin tim); di luar itu tidak ada.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim');

        return $ids === null ? $query : $query->whereIn('employee_id', $ids);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** Jam masuk/pulang menurut zona lokasi kerja. */
    public function localIn(): ?CarbonInterface
    {
        return $this->clock_in_at?->copy()->setTimezone($this->timezone);
    }

    public function localOut(): ?CarbonInterface
    {
        return $this->clock_out_at?->copy()->setTimezone($this->timezone);
    }

    /** Menghitung terlambat, pulang cepat, dan menit kerja dari jam absen dan jadwal yang tersalin di baris ini. */
    public function recalculate(): void
    {
        $in = $this->localIn();
        $out = $this->localOut();
        $day = $this->date->toDateString();
        $at = fn (?string $time) => $time ? Carbon::parse("$day $time", $this->timezone) : null;
        $start = $at($this->scheduled_start);
        $end = $at($this->scheduled_end);

        $late = $in && $start ? (int) $start->diffInMinutes($in, false) : 0;
        $early = $out && $end ? (int) $out->diffInMinutes($end, false) : 0;

        $this->late_minutes = $late > $this->tolerance_minutes ? $late : 0;
        $this->early_leave_minutes = max(0, $early);
        $this->work_minutes = $in && $out && $out->gt($in) ? max(0, (int) $in->diffInMinutes($out) - (int) $this->break_minutes) : 0;
    }
}
