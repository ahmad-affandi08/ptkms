<?php

namespace App\Domain\Hr\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Kandidat pada satu lowongan. Tahap berjalan maju: melamar → seleksi berkas → wawancara → penawaran → diterima; ditolak bisa dari tahap mana pun.
 * Diterima membuat data karyawan dan daftar onboarding.
 *
 * @property CarbonInterface|null $stage_changed_at
 */
class Candidate extends Model
{
    use Audited;

    /** Urutan tahap yang bisa dimajukan; "diterima" hanya lewat hire() dan "ditolak" lewat reject(). */
    public const PIPELINE = ['applied' => 'Melamar', 'screening' => 'Seleksi berkas', 'interview' => 'Wawancara', 'offer' => 'Penawaran'];

    public const STAGES = [...self::PIPELINE, 'hired' => 'Diterima', 'rejected' => 'Ditolak'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['expected_salary' => 'float', 'stage_changed_at' => 'datetime'];
    }

    /** @return BelongsTo<JobOpening, $this> */
    public function opening(): BelongsTo
    {
        return $this->belongsTo(JobOpening::class, 'job_opening_id');
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public function isFinal(): bool
    {
        return in_array($this->stage, ['hired', 'rejected'], true);
    }

    /** Tahap berikutnya di jalur (kosong di tahap penawaran: setelah itu diterima atau ditolak). */
    public function nextStage(): ?string
    {
        $keys = array_keys(self::PIPELINE);
        $i = array_search($this->stage, $keys, true);

        return $i === false ? null : ($keys[$i + 1] ?? null);
    }

    public function advance(): void
    {
        DB::transaction(function () {
            $fresh = static::lockForUpdate()->findOrFail($this->id);
            $next = $fresh->nextStage() ?? throw new DomainException('Kandidat ini sudah di tahap akhir jalur; terima atau tolak.');
            $fresh->update(['stage' => $next, 'stage_changed_at' => now()]);
        });
        $this->refresh();
    }

    public function reject(string $reason): void
    {
        DB::transaction(function () use ($reason) {
            $fresh = static::lockForUpdate()->findOrFail($this->id);
            $fresh->isFinal() && throw new DomainException('Kandidat ini sudah diputuskan.');
            $fresh->update(['stage' => 'rejected', 'stage_changed_at' => now(), 'rejection_reason' => $reason]);
        });
        $this->refresh();
    }

    /** Terima di tahap penawaran: buat karyawan (data dasar dari kandidat dan lowongan) dan daftar onboarding-nya. */
    public function hire(User $by, CarbonInterface $joinDate, string $employmentStatus): Employee
    {
        return DB::transaction(function () use ($joinDate, $employmentStatus) {
            $fresh = static::lockForUpdate()->with('opening')->findOrFail($this->id);
            $fresh->stage === 'offer' || throw new DomainException('Kandidat harus berada di tahap Penawaran untuk diterima.');
            array_key_exists($employmentStatus, Employee::EMPLOYMENT) || throw new DomainException('Status kepegawaian tidak dikenal.');

            // Jadwal bawaan dan lokasi bila hanya ada satu yang aktif; atasan diambil dari lowongan (bila diisi); akun login dilengkapi lewat daftar onboarding.
            $locations = WorkLocation::where('is_active', true)->limit(2)->pluck('id');
            $employee = Employee::create([
                'full_name' => $fresh->name, 'phone' => $fresh->phone, 'personal_email' => $fresh->email, 'department_id' => $fresh->opening->department_id, 'manager_id' => $fresh->opening->supervisor_id,
                'job_title' => $fresh->opening->title, 'employment_status' => $employmentStatus, 'join_date' => $joinDate->toDateString(),
                'work_schedule_id' => WorkSchedule::default()?->id, 'work_location_id' => $locations->count() === 1 ? $locations->first() : null,
                'notes' => "Direkrut dari lowongan {$fresh->opening->title}.",
            ]);
            OnboardingTask::startFor($employee);
            $fresh->update(['stage' => 'hired', 'stage_changed_at' => now(), 'employee_id' => $employee->id]);
            $this->refresh();

            return $employee;
        });
    }
}
