<?php

namespace App\Domain\Hr\Models;

use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Satu butir daftar onboarding karyawan baru.
 *
 * @property CarbonInterface|null $done_at
 */
class OnboardingTask extends Model
{
    /** Butir bawaan untuk setiap karyawan baru dari rekrutmen. */
    public const TEMPLATE = [
        'Tanda tangan kontrak kerja',
        'Lengkapi data pribadi, NPWP, dan rekening bank',
        'Daftarkan BPJS Kesehatan dan Ketenagakerjaan',
        'Buat akun login aplikasi KMS (akun belum dibuat otomatis)',
        'Periksa atasan, lokasi kerja, dan jadwal absen di data karyawan',
        'Serahkan kartu identitas, seragam, dan perlengkapan',
        'Orientasi perusahaan dan K3',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['done_at' => 'datetime'];
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    public static function startFor(Employee $employee): void
    {
        foreach (self::TEMPLATE as $i => $title) {
            static::create(['employee_id' => $employee->id, 'title' => $title, 'sort' => $i]);
        }
    }

    /** Centang atau batalkan centang. */
    public function toggle(User $by): void
    {
        $this->update($this->done_at ? ['done_at' => null, 'done_by' => null] : ['done_at' => now(), 'done_by' => $by->id]);
    }
}
