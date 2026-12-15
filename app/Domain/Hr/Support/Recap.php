<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Support\Biz;
use Carbon\CarbonInterface;

/** Rekap absensi bulanan per karyawan; angka ini yang nanti dipakai penggajian (potongan alfa, lembur). */
final class Recap
{
    public const COLUMNS = [
        'workdays' => 'Hari kerja', 'present' => 'Hadir', 'late_count' => 'Terlambat (kali)', 'late_minutes' => 'Terlambat (menit)',
        'early_count' => 'Pulang cepat (kali)', 'no_checkout' => 'Lupa absen pulang', 'sick' => 'Sakit', 'leave' => 'Cuti', 'permit' => 'Izin', 'absent' => 'Alfa',
        'work_hours' => 'Jam kerja', 'overtime_hours' => 'Lembur (jam)', 'overtime_weighted' => 'Lembur (jam setara)',
    ];

    /**
     * @param  list<int>|null  $employeeIds  null = semua karyawan
     * @return array<int, array<string, mixed>>
     */
    public static function month(CarbonInterface $month, ?array $employeeIds = null, ?int $departmentId = null): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $yesterday = Biz::today()->subDay();
        $holidays = Holiday::between($from, $to);
        // Alfa hanya dihitung sejak absensi dipakai; tanpa ini bulan sebelum sistem berjalan tampak alfa semua.
        $since = HrSettings::get('attendance_start') ?: Attendance::min('date');

        $employees = Employee::with(['department', 'schedule', 'shifts' => fn ($q) => $q->whereBetween('date', [$from->toDateString(), $to->toDateString()])->with('workSchedule')])->when($employeeIds !== null, fn ($q) => $q->whereIn('id', $employeeIds))
            ->when($departmentId, fn ($q) => $q->where('department_id', $departmentId))
            ->where(fn ($q) => $q->where('status', 'active')->orWhereBetween('end_date', [$from->toDateString(), $to->toDateString()])->orWhere('end_date', '>', $to->toDateString()))
            ->orderBy('full_name')->get();
        $ids = $employees->pluck('id');

        $attendances = Attendance::whereIn('employee_id', $ids)->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->groupBy('employee_id');
        $leaves = LeaveRequest::with('type')->whereIn('employee_id', $ids)->where('status', 'approved')->whereDate('start_date', '<=', $to)->whereDate('end_date', '>=', $from)->get()->groupBy('employee_id');
        $overtime = OvertimeRequest::whereIn('employee_id', $ids)->where('status', 'approved')->whereBetween('date', [$from->toDateString(), $to->toDateString()])->get()->groupBy('employee_id');

        return $employees->map(function (Employee $employee) use ($from, $to, $yesterday, $since, $holidays, $attendances, $leaves, $overtime) {
            $row = array_fill_keys(array_keys(self::COLUMNS), 0);
            $byDate = ($attendances[$employee->id] ?? collect())->keyBy(fn (Attendance $a) => $a->date->toDateString());
            $exempt = $employee->attendance_mode === 'exempt';

            for ($day = $from->copy(); $day->lte($to); $day = $day->copy()->addDay()) {
                $key = $day->toDateString();
                if (($employee->join_date && $day->lt($employee->join_date)) || ($employee->end_date && $day->gt($employee->end_date)) || ! Workdays::isWorkdayFor($employee, $day, $holidays)) {
                    continue;
                }
                $row['workdays']++;

                $leave = ($leaves[$employee->id] ?? collect())->first(fn (LeaveRequest $l) => $day->between($l->start_date, $l->end_date));
                $attendance = $byDate[$key] ?? null;
                if ($leave && ! $attendance) {
                    $weight = $leave->half_day ? 0.5 : 1;
                    $bucket = match ($leave->type->code) {
                        'SICK' => 'sick', 'ANNUAL' => 'leave', default => 'permit'
                    };
                    $row[$bucket] += $weight;
                } elseif ($attendance) {
                    $row['present']++;
                    $row['no_checkout'] += ! $attendance->clock_out_at && $day->lt(Biz::today()) ? 1 : 0;
                    $row['late_count'] += $attendance->late_minutes > 0 ? 1 : 0;
                    $row['late_minutes'] += $attendance->late_minutes;
                    $row['early_count'] += $attendance->early_leave_minutes > 0 ? 1 : 0;
                    $row['work_hours'] += $attendance->work_minutes / 60;
                } elseif ($exempt) {
                    $row['present']++;
                } elseif ($since && $day->gte($since) && $day->lte($yesterday)) {
                    $row['absent']++;
                }
            }

            foreach ($overtime[$employee->id] ?? [] as $ot) {
                $row['overtime_hours'] += $ot->hours;
                $row['overtime_weighted'] += $ot->weighted_hours;
            }
            $row['work_hours'] = round($row['work_hours'], 1);

            return ['employee' => $employee, ...$row];
        })->all();
    }
}
