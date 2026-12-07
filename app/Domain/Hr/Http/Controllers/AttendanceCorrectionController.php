<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\StoreAttendanceCorrectionRequest;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AttendanceCorrectionController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        // Seperti panel lama, daftar dibuka pada yang menunggu keputusan; "Semua status" menampilkan seluruhnya.
        $request->query->has('filters') || $request->query->set('filters', ['status' => 'pending']);

        return Inertia::render('admin/hr/attendance-corrections/index', [
            'table' => Table::make(AttendanceCorrection::visibleTo($user)->with('employee'), $request)
                ->search(['employee.full_name', 'reason'])
                ->sortable(['date', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $v === 'all' ? $q : $q->where('status', $v))
                ->map(function (AttendanceCorrection $c) use ($user) {
                    $decide = $c->canDecideBy($user);

                    return [
                        'id' => $c->id, 'date' => $c->date->toDateString(), 'employee' => $c->employee->full_name,
                        'clock_in' => $c->clock_in ? substr($c->clock_in, 0, 5) : null, 'clock_out' => $c->clock_out ? substr($c->clock_out, 0, 5) : null,
                        'reason' => $c->reason, 'status' => $c->status, 'status_label' => AttendanceCorrection::STATUSES[$c->status] ?? $c->status, 'note' => $c->decision_note,
                        'approve_url' => $decide ? route('admin.hr.attendance-corrections.approve', $c) : null,
                        'reject_url' => $decide ? route('admin.hr.attendance-corrections.reject', $c) : null,
                        'cancel_url' => $c->status === 'pending' && $c->employee->is(Staff::of($user)) ? route('admin.hr.attendance-corrections.cancel', $c) : null,
                    ];
                }),
            'filterOptions' => ['status' => [...AttendanceCorrection::STATUSES, 'all' => 'Semua status']],
            'urls' => ['create' => Staff::of($user) || $user->can('absensi.kelola') ? route('admin.hr.attendance-corrections.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $me = Staff::of($user);
        abort_unless($me || $user->can('absensi.kelola'), 403);
        $hr = $user->can('absensi.kelola');
        $window = (int) HrSettings::get('correction_window_days');

        return Inertia::render('admin/hr/attendance-corrections/create', [
            'employees' => $hr ? Employee::active()->orderBy('full_name')->pluck('full_name', 'id')->all() : null,
            'defaults' => ['employee_id' => $me ? (string) $me->id : '', 'date' => Biz::today()->toDateString()],
            'limit' => ['days' => $window, 'min' => $hr ? null : Biz::today()->subDays($window)->toDateString(), 'max' => Biz::today()->toDateString()],
            'urls' => ['index' => route('admin.hr.attendance-corrections.index'), 'store' => route('admin.hr.attendance-corrections.store')],
        ]);
    }

    public function store(StoreAttendanceCorrectionRequest $request): RedirectResponse
    {
        $employee = $request->target()->load('manager.user');
        $correction = AttendanceCorrection::create([...$request->safe()->only(['date', 'clock_in', 'clock_out', 'reason']), 'employee_id' => $employee->id]);

        $text = "{$employee->full_name} - {$correction->date->translatedFormat('d M Y')}: {$correction->reason}";
        $url = route('admin.hr.attendance-corrections.index');
        Bell::send($employee->manager?->user, 'Pengajuan koreksi absen', $text, $url);
        User::permission('absensi.kelola')->where('is_active', true)->get()->each(fn (User $hr) => Bell::send($hr, 'Pengajuan koreksi absen', $text, $url));

        return redirect()->route('admin.hr.attendance-corrections.index')->with('success', 'Koreksi absen diajukan.');
    }

    public function approve(Request $request, AttendanceCorrection $attendanceCorrection): RedirectResponse
    {
        $attendanceCorrection->approve($request->user());

        return back()->with('success', 'Koreksi disetujui, absensi diperbarui.');
    }

    public function reject(Request $request, AttendanceCorrection $attendanceCorrection): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], [], ['note' => 'alasan penolakan']);
        $attendanceCorrection->reject($request->user(), $data['note']);

        return back()->with('success', 'Koreksi ditolak.');
    }

    public function cancel(Request $request, AttendanceCorrection $attendanceCorrection): RedirectResponse
    {
        abort_unless($attendanceCorrection->employee->is(Staff::of($request->user())), 403);
        $attendanceCorrection->status === 'pending' || throw new DomainException('Hanya yang menunggu yang bisa dibatalkan.');
        $attendanceCorrection->update(['status' => 'cancelled']);

        return back()->with('success', 'Pengajuan dibatalkan.');
    }
}
