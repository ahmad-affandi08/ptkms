<?php

namespace App\Domain\Hr\Models;

use App\Domain\Hr\Support\Clock;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Bell;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonInterface $date
 * @property CarbonInterface|null $decided_at
 */
class AttendanceCorrection extends Model
{
    use Audited, LocksRow;

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'decided_at' => 'datetime'];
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

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /**
     * Ajukan koreksi untuk karyawan dan beri tahu atasan dan SDM.
     *
     * @param  array<string, mixed>  $data  date, clock_in, clock_out, reason
     */
    public static function file(Employee $employee, array $data): self
    {
        $correction = static::create([...Arr::only($data, ['date', 'clock_in', 'clock_out', 'reason']), 'employee_id' => $employee->id]);

        $text = "{$employee->full_name} - {$correction->date->translatedFormat('d M Y')}: {$correction->reason}";
        $url = route('admin.hr.attendance-corrections.index');
        Bell::send($employee->manager?->user, 'Pengajuan koreksi absen', $text, $url);
        User::permission('absensi.kelola')->where('is_active', true)->get()->each(fn (User $hr) => Bell::send($hr, 'Pengajuan koreksi absen', $text, $url));

        return $correction;
    }

    /** Pemohon membatalkan selama masih menunggu (pemeriksaan pemilik dilakukan pemanggil). */
    public function cancel(): void
    {
        DB::transaction(function () {
            $this->lockFresh();
            $this->status === 'pending' || throw new DomainException('Hanya yang menunggu yang bisa dibatalkan.');
            $this->update(['status' => 'cancelled']);
        });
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
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Koreksi tidak bisa disetujui.');

            $employee = $this->employee;
            $tz = Clock::timezone($employee);
            $schedule = $employee->scheduleOn($this->date);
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
        });
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) && filled($note) || throw new DomainException('Koreksi tidak bisa ditolak.');

            $this->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
    }
}
