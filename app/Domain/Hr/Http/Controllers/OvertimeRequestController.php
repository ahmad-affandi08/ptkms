<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\StoreOvertimeRequest;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\Workdays;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

class OvertimeRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/hr/overtime-requests/index', [
            'table' => Table::make(OvertimeRequest::visibleTo($user)->with('employee'), $request)
                ->search(['employee.full_name', 'reason'])
                ->sortable(['date', 'hours', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $q->where('status', $v))
                ->map(fn (OvertimeRequest $r) => [
                    'id' => $r->id, 'date' => $r->date->toDateString(), 'employee' => $r->employee->full_name, 'time' => substr($r->start_time, 0, 5).' – '.substr($r->end_time, 0, 5),
                    'reason' => $r->reason, 'hours' => $r->hours, 'day_label' => Overtime::DAY_TYPES[$r->day_type] ?? $r->day_type, 'weighted_hours' => $r->weighted_hours,
                    'status' => $r->status, 'status_label' => OvertimeRequest::STATUSES[$r->status] ?? $r->status, 'note' => $r->decision_note,
                    ...$this->actions($r, $user),
                ]),
            'filterOptions' => ['status' => OvertimeRequest::STATUSES],
            'urls' => ['create' => Staff::of($user) ? route('admin.hr.overtime-requests.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);

        return Inertia::render('admin/hr/overtime-requests/create', [
            'defaults' => ['date' => Biz::today()->toDateString()],
            'preview' => Inertia::optional(fn () => $this->preview($employee, $request)),
            'urls' => ['index' => route('admin.hr.overtime-requests.index'), 'store' => route('admin.hr.overtime-requests.store'), 'create' => route('admin.hr.overtime-requests.create')],
        ]);
    }

    public function store(StoreOvertimeRequest $request): RedirectResponse
    {
        OvertimeRequest::file(
            Staff::of($request->user()) ?? abort(403), Carbon::parse($request->input('date')), $request->input('start_time'), $request->input('end_time'), $request->input('reason'),
        );

        return redirect()->route('admin.hr.overtime-requests.index')->with('success', 'Pengajuan lembur terkirim.');
    }

    public function approve(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $overtimeRequest->approve($request->user());

        return back()->with('success', 'Lembur disetujui.');
    }

    public function reject(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], [], ['note' => 'alasan penolakan']);
        $overtimeRequest->reject($request->user(), $data['note']);

        return back()->with('success', 'Lembur ditolak.');
    }

    public function cancel(Request $request, OvertimeRequest $overtimeRequest): RedirectResponse
    {
        $overtimeRequest->cancel($request->user());

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    /** @return array<string, string|null> */
    private function actions(OvertimeRequest $r, User $user): array
    {
        $decide = $r->canDecideBy($user);

        return [
            'approve_url' => $decide ? route('admin.hr.overtime-requests.approve', $r) : null,
            'reject_url' => $decide ? route('admin.hr.overtime-requests.reject', $r) : null,
            'cancel_url' => $r->canCancelBy($user) ? route('admin.hr.overtime-requests.cancel', $r) : null,
        ];
    }

    /** @return array{hours: float, day_label: string, weighted: float, problem: string|null}|null */
    private function preview(Employee $employee, Request $request): ?array
    {
        $date = $request->query('date');
        $start = $request->query('start_time');
        $end = $request->query('end_time');
        $valid = fn ($v) => is_string($v) && preg_match('/^\d{2}:\d{2}$/', $v);
        if (! (is_string($date) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) && $valid($start) && $valid($end))) {
            return null;
        }
        $day = Carbon::parse($date);
        $hours = OvertimeRequest::hoursBetween($start, $end);
        $type = Workdays::dayType($employee->workSchedule(), $day);

        return [
            'hours' => $hours, 'day_label' => Overtime::DAY_TYPES[$type],
            'weighted' => Overtime::weighted($hours, $type, count($employee->workSchedule()->work_days ?? [1, 2, 3, 4, 5])),
            'problem' => OvertimeRequest::problem($employee, $day, $start, $end),
        ];
    }
}
