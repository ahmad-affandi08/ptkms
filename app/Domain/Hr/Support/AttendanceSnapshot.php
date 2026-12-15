<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use Carbon\CarbonInterface;

/** Keadaan absen satu karyawan hari ini (dipakai layar absen desktop dan aplikasi mobile supaya angkanya tidak bisa berbeda). */
final class AttendanceSnapshot
{
    /** @return array<string, mixed> */
    public static function for(Employee $employee): array
    {
        $employee->load(['location', 'schedule']);
        $today = Clock::current($employee);
        $schedule = $employee->scheduleOn(Clock::today($employee));
        $annual = LeaveLedger::annualType();
        $time = fn (?CarbonInterface $t) => $t?->format('H:i');

        return [
            'now' => now(Clock::timezone($employee))->toIso8601String(),
            'timezone' => $today->timezone ?? Clock::timezone($employee),
            'schedule' => $schedule ? substr($schedule->start_time, 0, 5).' – '.substr($schedule->end_time, 0, 5) : null,
            'employee' => ['name' => $employee->full_name, 'mode' => $employee->attendance_mode, 'location' => $employee->location?->name, 'radius_m' => $employee->location?->radius_m],
            'today' => $today ? [
                'in' => $time($today->localIn()), 'out' => $time($today->localOut()), 'late_minutes' => $today->late_minutes, 'early_leave_minutes' => $today->early_leave_minutes,
                'work_minutes' => $today->work_minutes,
            ] : null,
            'noLocation' => $employee->attendance_mode === 'office' && ! $employee->location,
            'selfie' => (bool) HrSettings::get('require_selfie'),
            'leaveBalance' => $annual ? LeaveLedger::available($employee, $annual) : null,
            'recent' => Attendance::where('employee_id', $employee->id)->orderByDesc('date')->limit(14)->get()->map(fn (Attendance $a) => [
                'id' => $a->id, 'date' => $a->date->toDateString(), 'in' => $time($a->localIn()), 'out' => $time($a->localOut()), 'late_minutes' => $a->late_minutes, 'mode' => $a->mode,
            ])->all(),
        ];
    }
}
