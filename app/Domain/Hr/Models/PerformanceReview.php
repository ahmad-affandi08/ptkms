<?php

namespace App\Domain\Hr\Models;

use App\Models\User;
use App\Support\Bell;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Lembar penilaian satu karyawan dalam satu siklus. Alur: pending → atasan mengisi (submitted) → karyawan membaca dan boleh menanggapi (acknowledged).
 *
 * @property array<string, int>|null $scores
 * @property CarbonInterface|null $submitted_at
 */
class PerformanceReview extends Model
{
    /** Kriteria tetap, masing-masing 1-5. */
    public const CRITERIA = ['quality' => 'Kualitas kerja', 'timeliness' => 'Ketepatan waktu', 'teamwork' => 'Kerja sama', 'initiative' => 'Inisiatif', 'discipline' => 'Disiplin dan kehadiran'];

    public const SCALE = [1 => 'Perlu perbaikan', 2 => 'Di bawah harapan', 3 => 'Sesuai harapan', 4 => 'Baik', 5 => 'Sangat baik'];

    public const STATUSES = ['pending' => 'Belum dinilai', 'submitted' => 'Sudah dinilai', 'acknowledged' => 'Sudah dibaca karyawan'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['scores' => 'array', 'average' => 'float', 'submitted_at' => 'datetime', 'acknowledged_at' => 'datetime'];
    }

    /** @return BelongsTo<ReviewCycle, $this> */
    public function cycle(): BelongsTo
    {
        return $this->belongsTo(ReviewCycle::class, 'review_cycle_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewer_id');
    }

    /**
     * Yang boleh dilihat pengguna: lembar yang ia nilai, hasil miliknya sendiri yang sudah terisi, dan semuanya bagi pemegang kinerja.kelola.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('kinerja.kelola')) {
            return $query;
        }

        return $query->where(fn (Builder $q) => $q->where('reviewer_id', $user->id)
            ->orWhere(fn (Builder $own) => $own->whereIn('status', ['submitted', 'acknowledged'])->whereHas('employee', fn ($e) => $e->where('user_id', $user->id))));
    }

    public function isOwner(User $user): bool
    {
        return $this->employee->user_id !== null && $this->employee->user_id === $user->id;
    }

    /** Penilai: atasan yang ditunjuk; lembar tanpa atasan diisi pemegang kinerja.kelola. Tidak pernah menilai diri sendiri. */
    public function canReviewBy(User $user): bool
    {
        return $this->status === 'pending' && $this->cycle->isOpen() && ! $this->isOwner($user)
            && ($this->reviewer_id === $user->id || ($this->reviewer_id === null && $user->can('kinerja.kelola')));
    }

    public function canAcknowledgeBy(User $user): bool
    {
        return $this->status === 'submitted' && $this->isOwner($user);
    }

    /**
     * @param  array<string, mixed>  $scores
     */
    public function submit(User $by, array $scores, ?string $strengths, ?string $improvements): void
    {
        $clean = [];
        foreach (array_keys(self::CRITERIA) as $key) {
            $v = (int) ($scores[$key] ?? 0);
            ($v >= 1 && $v <= 5) || throw new DomainException('Isi semua kriteria dengan nilai 1 sampai 5.');
            $clean[$key] = $v;
        }

        DB::transaction(function () use ($by, $clean, $strengths, $improvements) {
            $fresh = static::lockForUpdate()->findOrFail($this->id);
            $fresh->canReviewBy($by) || throw new DomainException('Penilaian ini tidak bisa Anda isi (sudah dinilai, siklus ditutup, atau bukan bawahan Anda).');
            $fresh->update([
                'reviewer_id' => $by->id, 'scores' => $clean, 'average' => round(array_sum($clean) / count($clean), 2), 'strengths' => $strengths, 'improvements' => $improvements,
                'status' => 'submitted', 'submitted_at' => now(),
            ]);
        });
        $this->refresh();

        Bell::send($this->employee->user, 'Hasil penilaian kinerja tersedia', "{$this->cycle->name}: nilai rata-rata {$this->average}. Buka untuk membaca masukan atasan.", route('admin.mobile.penilaian.show', $this), 'Baca', route('admin.mobile.penilaian.show', $this, absolute: false));
    }

    public function acknowledge(User $by, ?string $reply): void
    {
        DB::transaction(function () use ($by, $reply) {
            $fresh = static::lockForUpdate()->findOrFail($this->id);
            $fresh->canAcknowledgeBy($by) || throw new DomainException('Penilaian ini tidak bisa ditandai sudah dibaca.');
            $fresh->update(['status' => 'acknowledged', 'acknowledged_at' => now(), 'reply' => $reply]);
        });
        $this->refresh();
    }
}
