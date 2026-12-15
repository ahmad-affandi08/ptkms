<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use App\Support\Bell;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Satu siklus penilaian kinerja (mis. "Semester II 2026"). Dibuka SDM: tiap karyawan aktif mendapat lembar penilaian yang diisi atasannya.
 *
 * @property CarbonInterface $period_start
 * @property CarbonInterface $period_end
 * @property int|null $done_count dari withCount pada daftar siklus
 * @property float|string|null $avg_score dari withAvg pada daftar siklus
 */
class ReviewCycle extends Model
{
    use Audited;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['period_start' => 'date', 'period_end' => 'date'];
    }

    /** @return HasMany<PerformanceReview, $this> */
    public function reviews(): HasMany
    {
        return $this->hasMany(PerformanceReview::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** Buka siklus: satu lembar per karyawan aktif (yang sudah bekerja sejak sebelum periode berakhir), penilainya atasan langsung; atasan diberi tahu. */
    public static function start(string $name, CarbonInterface $from, CarbonInterface $to, User $by): self
    {
        $cycle = DB::transaction(function () use ($name, $from, $to, $by) {
            $cycle = static::create(['name' => $name, 'period_start' => $from, 'period_end' => $to, 'created_by' => $by->id]);
            $employees = Employee::active()->with('manager')->where(fn ($q) => $q->whereNull('join_date')->orWhereDate('join_date', '<=', $to))->get();
            $employees->isEmpty() && throw new DomainException('Belum ada karyawan aktif untuk dinilai.');
            foreach ($employees as $employee) {
                $cycle->reviews()->create(['employee_id' => $employee->id, 'reviewer_id' => $employee->manager?->user_id]);
            }

            return $cycle;
        });

        $cycle->reviews()->whereNotNull('reviewer_id')->get()->groupBy('reviewer_id')->each(function ($rows, $reviewerId) use ($cycle) {
            Bell::send(User::find($reviewerId), "Penilaian kinerja: {$cycle->name}", count($rows).' anggota tim menunggu penilaian Anda.', route('admin.mobile.penilaian.index'), 'Mulai menilai', route('admin.mobile.penilaian.index', absolute: false));
        });

        return $cycle;
    }

    public function close(): void
    {
        $this->isOpen() || throw new DomainException('Siklus sudah ditutup.');
        $this->update(['status' => 'closed']);
    }
}
