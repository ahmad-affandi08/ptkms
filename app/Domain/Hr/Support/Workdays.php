<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\WorkSchedule;
use Carbon\CarbonInterface;

/** Hari kerja = hari yang ada di jadwal dan bukan hari libur. Tanpa jadwal dipakai Senin–Jumat. */
final class Workdays
{
    /** @param array<string, string> $holidays hasil Holiday::between() */
    public static function isWorkday(?WorkSchedule $schedule, CarbonInterface $date, array $holidays): bool
    {
        return ! isset($holidays[$date->toDateString()]) && ($schedule?->isWorkDay($date) ?? $date->isWeekday());
    }

    /**
     * Hari kerja karyawan ini pada tanggal itu: shift yang ditugaskan menimpa jadwal tetap (libur shift = bukan hari kerja).
     *
     * @param  array<string, string>  $holidays  hasil Holiday::between()
     */
    public static function isWorkdayFor(Employee $employee, CarbonInterface $date, array $holidays): bool
    {
        $shift = $employee->shiftOn($date);

        return match (true) {
            $shift === null => self::isWorkday($employee->workSchedule(), $date, $holidays),
            $shift->isOff() => false,
            default => ! isset($holidays[$date->toDateString()]),
        };
    }

    /** Seperti dayType(), tetapi menghormati shift yang ditugaskan pada tanggal itu. */
    public static function dayTypeFor(Employee $employee, CarbonInterface $date): string
    {
        $shift = $employee->shiftOn($date);
        if ($shift === null) {
            return self::dayType($employee->workSchedule(), $date);
        }

        return match (true) {
            Holiday::whereDate('date', $date->toDateString())->exists() => 'holiday',
            $shift->isOff() => 'rest_day',
            default => 'workday',
        };
    }

    public static function count(?WorkSchedule $schedule, CarbonInterface $from, CarbonInterface $to): int
    {
        $holidays = Holiday::between($from, $to);
        $days = 0;
        for ($day = $from->copy()->startOfDay(); $day->lte($to); $day = $day->copy()->addDay()) {
            $days += self::isWorkday($schedule, $day, $holidays) ? 1 : 0;
        }

        return $days;
    }

    /** workday | rest_day (libur mingguan) | holiday (libur nasional/cuti bersama/perusahaan): menentukan pengali lembur. */
    public static function dayType(?WorkSchedule $schedule, CarbonInterface $date): string
    {
        return match (true) {
            Holiday::whereDate('date', $date->toDateString())->exists() => 'holiday',
            ! ($schedule?->isWorkDay($date) ?? $date->isWeekday()) => 'rest_day',
            default => 'workday',
        };
    }
}
