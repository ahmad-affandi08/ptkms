<?php

namespace App\Domain\Hr\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Jadwal satu karyawan pada satu tanggal: shift tertentu, atau libur (tanpa jadwal). Menimpa jadwal tetap pada hari itu.
 *
 * @property CarbonInterface $date
 */
class ShiftAssignment extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    /** @return BelongsTo<WorkSchedule, $this> */
    public function workSchedule(): BelongsTo
    {
        return $this->belongsTo(WorkSchedule::class);
    }

    public function isOff(): bool
    {
        return $this->work_schedule_id === null;
    }
}
