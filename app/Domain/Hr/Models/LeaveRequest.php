<?php

namespace App\Domain\Hr\Models;

use App\Domain\Hr\Support\LeaveLedger;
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
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * @property CarbonInterface $start_date
 * @property CarbonInterface $end_date
 * @property CarbonInterface|null $manager_at
 * @property CarbonInterface|null $hr_at
 */
class LeaveRequest extends Model implements HasMedia
{
    use Audited, InteractsWithMedia, LocksRow;

    public const STATUSES = [
        'pending_manager' => 'Menunggu atasan', 'pending_hr' => 'Menunggu SDM', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'days' => 'float', 'manager_at' => 'datetime', 'hr_at' => 'datetime'];
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('attachments')->useDisk('local');
    }

    /**
     * Baris yang boleh dilihat pengguna: semua bila punya izin penuh, selain itu dirinya dan bawahan (bila izin tim); di luar itu tidak ada.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->employeeIdsFor('cuti.kelola', 'cuti.setujui-tim');

        return $ids === null ? $query : $query->whereIn('employee_id', $ids);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<LeaveType, $this> */
    public function type(): BelongsTo
    {
        return $this->belongsTo(LeaveType::class, 'leave_type_id');
    }

    /** Jumlah hari yang dihitung: hari kerja (kalender untuk melahirkan/keguguran), setengah hari bila dipilih. */
    public static function countDays(Employee $employee, LeaveType $type, CarbonInterface $from, CarbonInterface $to, ?string $half): float
    {
        if ($half) {
            return 0.5;
        }

        return (float) ($type->counts_calendar_days ? $from->diffInDays($to) + 1 : Workdays::count($employee->workSchedule(), $from, $to));
    }

    /** Memeriksa aturan cuti; mengembalikan pesan kesalahan atau null bila boleh diajukan. */
    public static function problem(Employee $employee, LeaveType $type, CarbonInterface $from, CarbonInterface $to, ?string $half): ?string
    {
        $days = self::countDays($employee, $type, $from, $to, $half);

        return match (true) {
            $to->lt($from) => 'Tanggal selesai tidak boleh sebelum tanggal mulai.',
            $half && ! $from->isSameDay($to) => 'Setengah hari hanya untuk satu hari.',
            $half && $type->counts_calendar_days => 'Jenis cuti ini tidak bisa setengah hari.',
            $type->gender && $employee->gender !== $type->gender => 'Jenis cuti ini tidak berlaku untuk Anda.',
            $days <= 0 => 'Tanggal yang dipilih bukan hari kerja (akhir pekan atau hari libur).',
            $type->max_days !== null && $days > $type->max_days => "Hak {$type->name} paling banyak {$type->max_days} hari.",
            self::overlaps($employee, $from, $to) => 'Sudah ada pengajuan cuti pada tanggal tersebut.',
            $type->uses_balance && $days > LeaveLedger::available($employee, $type, $from) => 'Saldo cuti tidak cukup (tersedia '.LeaveLedger::available($employee, $type, $from).' hari).',
            default => null,
        };
    }

    /**
     * Hitungan hari, saldo, dan masalah sebelum diajukan (masukan mentah dari query; null bila belum lengkap). Dipakai form desktop dan mobile.
     *
     * @return array{days: float, balance: float|null, problem: string|null, attachment_required: bool}|null
     */
    public static function preview(Employee $employee, mixed $typeId, mixed $start, mixed $end, mixed $half): ?array
    {
        $date = fn (mixed $v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) ? Carbon::parse($v) : null;
        $type = LeaveType::whereKey($typeId)->first();
        $from = $date($start);
        $to = $date($end);
        if (! $type || ! $from || ! $to) {
            return null;
        }
        $half = is_string($half) && $half !== '' ? $half : null;

        return [
            'days' => self::countDays($employee, $type, $from, $to, $half),
            'balance' => $type->uses_balance ? LeaveLedger::available($employee, $type, $from) : null,
            'problem' => self::problem($employee, $type, $from, $to, $half),
            'attachment_required' => $type->attachment_after_days !== null && self::countDays($employee, $type, $from, $to, null) > $type->attachment_after_days,
        ];
    }

    private static function overlaps(Employee $employee, CarbonInterface $from, CarbonInterface $to): bool
    {
        return static::where('employee_id', $employee->id)->whereNotIn('status', ['rejected', 'cancelled'])
            ->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->exists();
    }

    public static function file(Employee $employee, LeaveType $type, CarbonInterface $from, CarbonInterface $to, ?string $half = null, ?string $reason = null, ?string $phone = null): self
    {
        $request = DB::transaction(function () use ($employee, $type, $from, $to, $half, $reason, $phone) {
            // Baris karyawan dikunci: dua pengajuan cepat dari orang yang sama dicek satu per satu (tumpang tindih dan saldo).
            Employee::whereKey($employee->id)->lockForUpdate()->value('id');
            ($problem = self::problem($employee, $type, $from, $to, $half)) && throw new DomainException($problem);

            return static::create([
                'employee_id' => $employee->id, 'leave_type_id' => $type->id, 'start_date' => $from, 'end_date' => $to, 'half_day' => $half,
                'days' => self::countDays($employee, $type, $from, $to, $half), 'reason' => $reason, 'contact_phone' => $phone,
                'status' => $employee->manager?->user_id ? 'pending_manager' : 'pending_hr',
            ]);
        });

        $label = "{$employee->full_name} mengajukan {$type->name} {$request->period()}";
        $request->status === 'pending_manager'
            ? Bell::send($employee->manager->user, 'Pengajuan cuti baru', $label, route('admin.hr.leave-requests.index'))
            : self::tellHr('Pengajuan cuti baru', $label);

        return $request;
    }

    public function period(): string
    {
        $fmt = fn (CarbonInterface $d) => $d->translatedFormat('d M Y');

        return $this->start_date->isSameDay($this->end_date) ? $fmt($this->start_date) : $fmt($this->start_date).' – '.$fmt($this->end_date);
    }

    // --- Keputusan -------------------------------------------------------------------------------------------------

    private function isOwn(User $user): bool
    {
        return $user->employee?->is($this->employee) ?? false;
    }

    public function canHrDecide(User $user): bool
    {
        return in_array($this->status, ['pending_manager', 'pending_hr'], true) && $user->can('cuti.kelola') && ! $this->isOwn($user);
    }

    public function canManagerDecide(User $user): bool
    {
        return $this->status === 'pending_manager' && $user->can('cuti.setujui-tim') && ! $this->isOwn($user) && ($user->employee?->isSubordinate($this->employee) ?? false);
    }

    public function canDecideBy(User $user): bool
    {
        return $this->canHrDecide($user) || $this->canManagerDecide($user);
    }

    /** Pemilik boleh membatalkan selama menunggu atau cuti yang disetujui belum mulai; SDM boleh membatalkan kapan saja sebelum selesai. */
    public function canCancelBy(User $user): bool
    {
        $open = in_array($this->status, ['pending_manager', 'pending_hr'], true) || ($this->status === 'approved' && $this->end_date->gte(Biz::today()));

        return $open && (($this->isOwn($user) && ($this->status !== 'approved' || $this->start_date->gt(Biz::today()))) || $user->can('cuti.kelola'));
    }

    public function approve(User $by, ?string $note = null): void
    {
        $step = DB::transaction(function () use ($by, $note) {
            // Dikunci dan dicek ulang: dua klik "Setujui" (atau SDM dan atasan bersamaan) tidak memotong saldo dua kali.
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Pengajuan tidak bisa disetujui oleh Anda (mungkin sudah diputuskan).');

            if ($this->canHrDecide($by)) {
                $this->update(['status' => 'approved', 'hr_id' => $by->id, 'hr_at' => now(), 'hr_note' => $note]);
                $this->type->uses_balance && LeaveBalance::create([
                    'employee_id' => $this->employee_id, 'leave_type_id' => $this->leave_type_id, 'kind' => 'usage', 'days' => -$this->days,
                    'effective_date' => $this->start_date, 'leave_request_id' => $this->id, 'note' => "Cuti {$this->period()}",
                ]);

                return 'hr';
            }

            $this->update(['status' => 'pending_hr', 'manager_id' => $by->id, 'manager_at' => now(), 'manager_note' => $note]);

            return 'manager';
        });

        if ($step === 'hr') {
            Bell::send($this->employee->user, 'Cuti disetujui', "{$this->type->name} {$this->period()} disetujui.", route('admin.hr.leave-requests.index'));

            return;
        }
        self::tellHr('Cuti menunggu persetujuan SDM', "{$this->employee->full_name} - {$this->type->name} {$this->period()} sudah disetujui atasan.");
        Bell::send($this->employee->user, 'Cuti disetujui atasan', "{$this->type->name} {$this->period()} menunggu SDM.", route('admin.hr.leave-requests.index'));
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            ($this->canDecideBy($by) && filled($note)) || throw new DomainException('Pengajuan tidak bisa ditolak.');

            $this->update($this->canHrDecide($by)
                ? ['status' => 'rejected', 'hr_id' => $by->id, 'hr_at' => now(), 'hr_note' => $note]
                : ['status' => 'rejected', 'manager_id' => $by->id, 'manager_at' => now(), 'manager_note' => $note]);
        });
        Bell::send($this->employee->user, 'Cuti ditolak', "{$this->type->name} {$this->period()} ditolak: $note", route('admin.hr.leave-requests.index'));
    }

    public function cancel(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canCancelBy($by) || throw new DomainException('Pengajuan tidak bisa dibatalkan.');

            LeaveBalance::where('leave_request_id', $this->id)->get()->each->delete(); // pemakaian dikembalikan
            $this->update(['status' => 'cancelled']);
        });
    }

    private static function tellHr(string $title, string $body): void
    {
        User::permission('cuti.kelola')->where('is_active', true)->get()
            ->each(fn (User $hr) => Bell::send($hr, $title, $body, route('admin.hr.leave-requests.index')));
    }
}
