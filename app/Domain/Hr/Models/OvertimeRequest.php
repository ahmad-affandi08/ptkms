<?php

namespace App\Domain\Hr\Models;

use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Hr\Support\Workdays;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonInterface $date
 * @property CarbonInterface|null $decided_at
 */
class OvertimeRequest extends Model
{
    use Audited, LocksRow;

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date', 'hours' => 'float', 'weighted_hours' => 'float', 'decided_at' => 'datetime'];
    }

    /**
     * Baris yang boleh dilihat pengguna: semua bila punya izin penuh, selain itu dirinya dan bawahan (bila izin tim); di luar itu tidak ada.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->employeeIdsFor('lembur.kelola', 'lembur.setujui-tim');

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

    /** Lembur dalam satu hari (jam mulai sampai jam selesai di hari yang sama); lewat tengah malam diajukan sebagai dua hari. */
    public static function hoursBetween(string $start, string $end): float
    {
        $minutes = Carbon::parse($start)->diffInMinutes(Carbon::parse($end), false);

        return $minutes > 0 ? round($minutes / 60, 2) : 0.0;
    }

    /** Jam lembur hari kerja yang sudah diajukan/disetujui pada minggu (Senin–Minggu) tanggal itu, selain pengajuan ini; lembur hari libur tidak dihitung (PP 35/2021 Pasal 26 ayat 2). */
    private static function weekHours(Employee $employee, CarbonInterface $date, ?int $except = null): float
    {
        return (float) static::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])->where('day_type', 'workday')
            ->whereBetween('date', [$date->copy()->startOfWeek()->toDateString(), $date->copy()->endOfWeek()->toDateString()])
            ->when($except, fn ($q) => $q->whereKeyNot($except))->sum('hours');
    }

    public static function problem(Employee $employee, CarbonInterface $date, string $start, string $end): ?string
    {
        $hours = self::hoursBetween($start, $end);
        $dayHours = (float) static::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])->whereDate('date', $date)->sum('hours');
        $back = (int) HrSettings::get('overtime_back_days');
        $workday = Workdays::dayTypeFor($employee, $date) === 'workday';
        $max = $workday ? Overtime::MAX_DAILY_HOURS : Overtime::MAX_REST_DAY_HOURS;

        return match (true) {
            $hours <= 0 => 'Jam selesai harus setelah jam mulai (lembur melewati tengah malam diajukan terpisah per hari).',
            $date->gt(Biz::today()->addDays(14)) => 'Lembur hanya bisa diajukan paling jauh 14 hari ke depan.',
            $date->lt(Biz::today()->subDays($back)) => "Lembur hanya bisa diajukan paling lama $back hari setelah kejadian.",
            $dayHours + $hours > $max => 'Lembur paling banyak '.$max.' jam sehari '.($workday ? 'di hari kerja (PP 35/2021 Pasal 26)' : 'di hari libur (Kepmenakertrans 102/2004 Pasal 11)').'; sudah ada '.$dayHours.' jam pada tanggal itu.',
            $workday && self::weekHours($employee, $date) + $hours > Overtime::MAX_WEEKLY_HOURS => 'Lembur di hari kerja paling banyak '.Overtime::MAX_WEEKLY_HOURS.' jam seminggu (PP 35/2021 Pasal 26).',
            default => null,
        };
    }

    /**
     * Jam, pengali, dan masalah sebelum diajukan (masukan mentah dari query; null bila belum lengkap). Dipakai form desktop dan mobile.
     *
     * @return array{hours: float, day_label: string, weighted: float, problem: string|null}|null
     */
    public static function preview(Employee $employee, mixed $date, mixed $start, mixed $end): ?array
    {
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{2}:\d{2}$/', $v);
        if (! (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $valid($start) && $valid($end))) {
            return null;
        }
        $day = Carbon::parse($date);
        $hours = self::hoursBetween($start, $end);
        $type = Workdays::dayTypeFor($employee, $day);

        return [
            'hours' => $hours, 'day_label' => Overtime::DAY_TYPES[$type],
            'weighted' => Overtime::weighted($hours, $type, count($employee->workSchedule()->work_days ?? [1, 2, 3, 4, 5])),
            'problem' => self::problem($employee, $day, $start, $end),
        ];
    }

    public static function file(Employee $employee, CarbonInterface $date, string $start, string $end, string $reason): self
    {
        ($problem = self::problem($employee, $date, $start, $end)) && throw new DomainException($problem);

        $schedule = $employee->workSchedule();
        $hours = self::hoursBetween($start, $end);
        $dayType = Workdays::dayTypeFor($employee, $date);

        $request = static::create([
            'employee_id' => $employee->id, 'date' => $date, 'start_time' => $start, 'end_time' => $end, 'hours' => $hours, 'day_type' => $dayType,
            'weighted_hours' => Overtime::weighted($hours, $dayType, count($schedule->work_days ?? [1, 2, 3, 4, 5])), 'reason' => $reason,
        ]);

        $text = "{$employee->full_name}: {$request->hours} jam pada {$date->translatedFormat('d M Y')}";
        Bell::send($employee->manager?->user, 'Pengajuan lembur baru', $text, route('admin.hr.overtime-requests.index'));
        User::permission('lembur.kelola')->where('is_active', true)->get()->each(fn (User $hr) => Bell::send($hr, 'Pengajuan lembur baru', $text, route('admin.hr.overtime-requests.index')));

        return $request;
    }

    public function canDecideBy(User $user): bool
    {
        $mine = $user->employee;
        if ($this->status !== 'pending' || ($mine && $mine->is($this->employee))) {
            return false;
        }

        return $user->can('lembur.kelola') || ($user->can('lembur.setujui-tim') && $mine?->isSubordinate($this->employee));
    }

    public function canCancelBy(User $user): bool
    {
        return $this->status === 'pending' && ($user->employee?->is($this->employee) || $user->can('lembur.kelola'));
    }

    public function approve(User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Pengajuan tidak bisa disetujui oleh Anda.');
            $this->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
        Bell::send($this->employee->user, 'Lembur disetujui', "{$this->hours} jam pada {$this->date->translatedFormat('d M Y')} disetujui.", route('admin.hr.overtime-requests.index'));
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            ($this->canDecideBy($by) && filled($note)) || throw new DomainException('Pengajuan tidak bisa ditolak.');
            $this->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });
        Bell::send($this->employee->user, 'Lembur ditolak', "{$this->date->translatedFormat('d M Y')}: $note", route('admin.hr.overtime-requests.index'));
    }

    public function cancel(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canCancelBy($by) || throw new DomainException('Pengajuan tidak bisa dibatalkan.');
            $this->update(['status' => 'cancelled']);
        });
    }
}
