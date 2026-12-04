<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Http\Requests\ClockRequest;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use Carbon\CarbonInterface;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Halaman absen untuk ponsel: tombol masuk/pulang, lokasi dari GPS peramban, dan selfie. Jam yang dipakai selalu jam server. */
class MyAttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $employee->attendance_mode === 'exempt' && abort(403, 'Anda tidak diwajibkan absen.');
        $employee->load(['location', 'schedule']);
        $today = Clock::current($employee);
        $schedule = $employee->workSchedule();
        $annual = LeaveLedger::annualType();
        $time = fn (?CarbonInterface $t) => $t?->format('H:i');

        return Inertia::render('admin/hr/my-attendance/index', [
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
            'urls' => [
                'clock_in' => route('admin.hr.my-attendance.clock-in'), 'clock_out' => route('admin.hr.my-attendance.clock-out'),
                'leave' => route('admin.hr.leave-requests.create'), 'overtime' => route('admin.hr.overtime-requests.create'), 'correction' => route('admin.hr.attendance-corrections.create'),
                'leave_list' => route('admin.hr.leave-requests.index'), 'overtime_list' => route('admin.hr.overtime-requests.index'), 'correction_list' => route('admin.hr.attendance-corrections.index'),
            ],
        ]);
    }

    public function clockIn(ClockRequest $request): RedirectResponse
    {
        $attendance = Clock::in(
            Staff::of($request->user()) ?? abort(403), $this->num($request, 'latitude'), $this->num($request, 'longitude'), $this->accuracy($request),
            $this->photo($request), $request->input('note'),
        );

        return back()->with('success', 'Absen masuk tercatat'.($attendance->late_minutes ? " (terlambat {$attendance->late_minutes} menit)" : '').'.');
    }

    public function clockOut(ClockRequest $request): RedirectResponse
    {
        $attendance = Clock::out(
            Staff::of($request->user()) ?? abort(403), $this->num($request, 'latitude'), $this->num($request, 'longitude'), $this->accuracy($request), $this->photo($request),
        );

        return back()->with('success', 'Absen pulang tercatat'.($attendance->early_leave_minutes ? " (lebih cepat {$attendance->early_leave_minutes} menit)" : '').'.');
    }

    private function num(ClockRequest $request, string $key): ?float
    {
        return $request->filled($key) ? (float) $request->input($key) : null;
    }

    private function accuracy(ClockRequest $request): ?int
    {
        return $request->filled('accuracy') ? (int) round((float) $request->input('accuracy')) : null;
    }

    private function photo(ClockRequest $request): ?string
    {
        $file = $request->file('photo');

        return $file ? (file_get_contents($file->getRealPath()) ?: null) : null;
    }
}
