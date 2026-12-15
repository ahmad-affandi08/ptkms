<?php

namespace App\Domain\Hr\Models;

use App\Domain\Payroll\Models\Compensation;
use App\Models\Concerns\Audited;
use App\Models\User;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;
use Spatie\Image\Enums\Fit;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/**
 * @property CarbonInterface|null $birth_date
 * @property CarbonInterface|null $join_date
 * @property CarbonInterface|null $end_date
 * @property CarbonInterface|null $contract_end_date
 */
#[UseFactory(EmployeeFactory::class)]
class Employee extends Model implements HasMedia
{
    use Audited { getActivitylogOptions as private auditedOptions; }

    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    use InteractsWithMedia;

    public const STATUSES = ['active' => 'Aktif', 'resigned' => 'Mengundurkan diri', 'terminated' => 'Diberhentikan'];

    public const EMPLOYMENT = ['probation' => 'Masa percobaan', 'pkwt' => 'PKWT (kontrak)', 'pkwtt' => 'PKWTT (tetap)', 'magang' => 'Magang', 'harian' => 'Harian lepas'];

    public const ATTENDANCE_MODES = ['office' => 'Kantor (dibatasi radius lokasi)', 'field' => 'Lapangan (bebas lokasi, lokasi dicatat)', 'exempt' => 'Tidak wajib absen'];

    public const MARITAL = ['TK' => 'Tidak kawin (TK)', 'K' => 'Kawin (K)', 'K/I' => 'Kawin, penghasilan istri digabung (K/I)'];

    public const RELIGIONS = ['Islam', 'Kristen', 'Katolik', 'Hindu', 'Buddha', 'Konghucu', 'Lainnya'];

    /** Tidak boleh masuk log audit: data pribadi yang sensitif. */
    private const SENSITIVE = ['nik', 'npwp', 'bpjs_kesehatan_no', 'bpjs_ketenagakerjaan_no', 'bank_account_no'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date', 'join_date' => 'date', 'contract_end_date' => 'date', 'end_date' => 'date',
            'nik' => 'encrypted', 'npwp' => 'encrypted', 'bpjs_kesehatan_no' => 'encrypted',
            'bpjs_ketenagakerjaan_no' => 'encrypted', 'bank_account_no' => 'encrypted',
        ];
    }

    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditedOptions()->logExcept([...self::SENSITIVE, 'updated_at', 'password']);
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('documents')->useDisk('local');
        // Foto profil: satu berkas (yang baru menggantikan yang lama), disk privat, dilayani lewat rute berotorisasi.
        $this->addMediaCollection('photo')->useDisk('local')->singleFile()->acceptsMimeTypes(['image/jpeg', 'image/png', 'image/webp']);
    }

    public function registerMediaConversions(?Media $media = null): void
    {
        $this->addMediaConversion('thumb')->nonQueued()->performOnCollections('photo')->fit(Fit::Crop, 192, 192)->format('webp');
    }

    /** Alamat foto (kecil untuk daftar/avatar, `full` untuk aslinya), atau null bila belum ada. `?v` memutus cache saat foto diganti. */
    public function photoUrl(bool $full = false): ?string
    {
        $media = $this->getFirstMedia('photo');

        return $media ? route('admin.hr.employees.photo', [$this, 'v' => $media->id, ...($full ? ['size' => 'full'] : [])]) : null;
    }

    protected static function booted(): void
    {
        static::creating(function (self $employee) {
            $employee->employee_no = filled($employee->employee_no) ? $employee->employee_no : DocumentNumber::code($employee, 'employee_no', 'KMS');
        });
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Department, $this> */
    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class);
    }

    /** @return BelongsTo<Employee, $this> */
    public function manager(): BelongsTo
    {
        return $this->belongsTo(self::class, 'manager_id');
    }

    /** @return HasMany<Employee, $this> */
    public function reports(): HasMany
    {
        return $this->hasMany(self::class, 'manager_id');
    }

    /** @return BelongsTo<WorkSchedule, $this> */
    public function schedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class, 'work_schedule_id');
    }

    /** @return BelongsTo<WorkLocation, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(WorkLocation::class, 'work_location_id');
    }

    /** @return HasOne<Compensation, $this> */
    public function compensation(): HasOne
    {
        return $this->hasOne(Compensation::class);
    }

    /** @return HasMany<EmployeeContract, $this> */
    public function contracts(): HasMany
    {
        return $this->hasMany(EmployeeContract::class)->orderByDesc('start_date');
    }

    /** @return HasMany<Attendance, $this> */
    public function attendances(): HasMany
    {
        return $this->hasMany(Attendance::class);
    }

    /** @return HasMany<LeaveRequest, $this> */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /** @return HasMany<LeaveBalance, $this> */
    public function leaveBalances(): HasMany
    {
        return $this->hasMany(LeaveBalance::class);
    }

    /**
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('status', 'active');
    }

    /**
     * Pemegang izin karyawan melihat semua; selain itu hanya data dirinya sendiri.
     *
     * @param  Builder<Employee>  $query
     * @return Builder<Employee>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->canAny(['karyawan.lihat', 'karyawan.kelola']) ? $query : $query->whereKey($user->employee->id ?? 0);
    }

    public function workSchedule(): ?WorkSchedule
    {
        return $this->schedule ?? WorkSchedule::default();
    }

    /** @return HasMany<OnboardingTask, $this> */
    public function onboardingTasks(): HasMany
    {
        return $this->hasMany(OnboardingTask::class);
    }

    /** @return HasMany<ShiftAssignment, $this> */
    public function shifts(): HasMany
    {
        return $this->hasMany(ShiftAssignment::class);
    }

    /** Penugasan shift pada tanggal itu, bila ada. Memakai relasi `shifts` yang sudah dimuat agar rekap sebulan tidak mengulang query per hari. */
    public function shiftOn(CarbonInterface $date): ?ShiftAssignment
    {
        $key = $date->toDateString();

        return $this->relationLoaded('shifts')
            ? $this->shifts->first(fn (ShiftAssignment $s) => $s->date->toDateString() === $key)
            : $this->shifts()->whereDate('date', $key)->first();
    }

    /** Jadwal yang berlaku pada tanggal itu: shift yang ditugaskan, kalau tidak jadwal tetap karyawan (hari libur shift memakai jadwal tetap untuk jam acuannya). */
    public function scheduleOn(CarbonInterface $date): ?WorkSchedule
    {
        $shift = $this->shiftOn($date);

        return $shift && ! $shift->isOff() ? $shift->workSchedule : $this->workSchedule();
    }

    /**
     * Semua bawahan, langsung maupun tidak langsung.
     *
     * @return list<int>
     */
    public function subordinateIds(): array
    {
        // Satu query rekursif (UNION menghentikan putaran bila data atasan saling menunjuk); dulu memuat seluruh tabel karyawan di PHP.
        $rows = DB::select(
            'with recursive sub (id) as (select id from employees where manager_id = ? union select e.id from employees e join sub on e.manager_id = sub.id) select id from sub where id <> ?',
            [$this->id, $this->id],
        );

        $ids = [];
        foreach ($rows as $row) {
            $ids[] = (int) $row->id;
        }

        return $ids;
    }

    public function isSubordinate(self $other): bool
    {
        return in_array($other->id, $this->subordinateIds(), true);
    }
}
