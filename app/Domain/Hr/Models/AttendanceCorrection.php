<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use App\Domain\Hr\Support\Clock;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;
use App\Models\User;

/**
 * @property CarbonInterface $date
 */
class AttendanceCorrection extends Model
{
    use Audited;

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'decided_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** SDM memutuskan semuanya; atasan hanya untuk bawahannya; tidak ada yang memutuskan koreksinya sendiri. */
    public function canDecideBy(User $user): bool
    {
        $mine = $user->employee;
        if ($this->status !== 'pending' || ($mine && $mine->is($this->employee))) {
            return false;
        }

        return $user->can('absensi.kelola') || ($user->can('absensi.lihat-tim') && $mine?->isSubordinate($this->employee));
    }

    public function approve(User $by, ?string $note = null): void
    {
        $this->canDecideBy($by) || throw new LogicException('Koreksi tidak bisa disetujui.');

        $employee = $this->employee;
        $tz = Clock::timezone($employee);
        $schedule = $employee->workSchedule();
        $day = $this->date->toDateString();
        $utc = fn (?string $time) => $time ? Carbon::parse("$day $time", $tz)->utc() : null;

        $attendance = Attendance::firstOrNew(['employee_id' => $employee->id, 'date' => $day]);
        $attendance->fill([
            'timezone' => $attendance->exists ? $attendance->timezone : $tz,
            'scheduled_start' => $attendance->scheduled_start ?? $schedule?->start_time, 'scheduled_end' => $attendance->scheduled_end ?? $schedule?->end_time,
            'break_minutes' => $attendance->exists ? $attendance->break_minutes : ($schedule->break_minutes ?? 0),
            'tolerance_minutes' => $attendance->exists ? $attendance->tolerance_minutes : ($schedule->late_tolerance_minutes ?? 0),
            'clock_in_at' => $utc($this->clock_in) ?? $attendance->clock_in_at, 'clock_out_at' => $utc($this->clock_out) ?? $attendance->clock_out_at,
            'source' => 'correction', 'note' => $this->reason,
        ]);
        $attendance->recalculate();
        $attendance->save();

        $this->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
    }

    public function reject(User $by, string $note): void
    {
        $this->canDecideBy($by) && filled($note) || throw new LogicException('Koreksi tidak bisa ditolak.');

        $this->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
    }
}
