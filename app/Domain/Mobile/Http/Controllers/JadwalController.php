<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\ShiftAssignment;
use App\Domain\Hr\Models\WorkSchedule;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\Workdays;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Jadwal kerja karyawan 14 hari ke depan: shift yang ditugaskan, kalau tidak jadwal tetap; libur ditandai. */
class JadwalController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $today = Clock::today($employee);
        $last = $today->copy()->addDays(13);
        $holidays = Holiday::between($today, $last);
        $employee->setRelation('shifts', ShiftAssignment::where('employee_id', $employee->id)->whereBetween('date', [$today->toDateString(), $last->toDateString()])->with('workSchedule')->get());
        $hours = fn (?WorkSchedule $s) => $s ? substr($s->start_time, 0, 5).' – '.substr($s->end_time, 0, 5) : null;

        $days = [];
        for ($day = $today->copy(); $day->lte($last); $day = $day->copy()->addDay()) {
            $shift = $employee->shiftOn($day);
            $working = Workdays::isWorkdayFor($employee, $day, $holidays);
            $days[] = [
                'date' => $day->toDateString(), 'today' => $day->isSameDay($today),
                'state' => $working ? 'work' : (isset($holidays[$day->toDateString()]) ? 'holiday' : 'off'),
                'label' => $holidays[$day->toDateString()] ?? null,
                'shift' => $working ? $employee->scheduleOn($day)?->name : null,
                'hours' => $working ? $hours($employee->scheduleOn($day)) : null, 'assigned' => $shift !== null,
            ];
        }

        return Inertia::render('admin/m/jadwal', ['days' => $days, 'home' => route('admin.mobile.saya')]);
    }
}
