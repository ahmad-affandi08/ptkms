<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\StoreLeaveRequest;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class LeaveRequestController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/hr/leave-requests/index', [
            'table' => Table::make(LeaveRequest::visibleTo($user)->with(['employee', 'type']), $request)
                ->search(['employee.full_name', 'type.name', 'reason'])
                ->sortable(['start_date', 'days', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $q->where('status', $v))
                ->map(fn (LeaveRequest $r) => [
                    'id' => $r->id, 'employee' => $r->employee->full_name, 'type' => $r->type->name, 'reason' => $r->reason, 'period' => $r->period(),
                    'start_date' => $r->start_date->toDateString(), 'days' => $r->days, 'status' => $r->status, 'status_label' => LeaveRequest::STATUSES[$r->status] ?? $r->status,
                    'note' => $r->hr_note ?: $r->manager_note, 'url' => route('admin.hr.leave-requests.show', $r), ...$this->actions($r, $user),
                ]),
            'filterOptions' => ['status' => LeaveRequest::STATUSES],
            'urls' => ['create' => Staff::of($user) ? route('admin.hr.leave-requests.create') : null],
        ]);
    }

    public function show(Request $request, LeaveRequest $leaveRequest): Response
    {
        $leaveRequest->load(['employee', 'type']);
        $r = $leaveRequest;

        return Inertia::render('admin/hr/leave-requests/show', [
            'leave' => [
                'id' => $r->id, 'employee' => $r->employee->full_name, 'type' => $r->type->name, 'period' => $r->period(), 'days' => $r->days,
                'half_day' => $r->half_day, 'reason' => $r->reason, 'contact_phone' => $r->contact_phone, 'status' => $r->status, 'status_label' => LeaveRequest::STATUSES[$r->status] ?? $r->status,
                'manager_note' => $r->manager_note, 'manager_at' => $r->manager_at?->toDateTimeString(), 'hr_note' => $r->hr_note, 'hr_at' => $r->hr_at?->toDateTimeString(),
                'created_at' => $r->created_at?->toDateTimeString(),
                'attachments' => $r->getMedia('attachments')->map(fn (Media $m) => ['id' => $m->id, 'name' => $m->file_name, 'size' => $m->size, 'url' => route('admin.hr.leave-requests.attachments.show', [$r, $m->id])])->all(),
                ...$this->actions($r, $request->user()),
            ],
            'urls' => ['index' => route('admin.hr.leave-requests.index')],
        ]);
    }

    public function create(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $balance = LeaveLedger::annualType();
        $balance && LeaveLedger::ensureGranted($employee);

        return Inertia::render('admin/hr/leave-requests/create', [
            'types' => LeaveType::forGender($employee->gender)->get()->map(fn (LeaveType $t) => [
                'value' => (string) $t->id, 'label' => $t->name, 'basis' => $t->basis, 'calendar' => $t->counts_calendar_days,
            ])->all(),
            'defaults' => ['contact_phone' => (string) $employee->phone],
            // Hitungan hari dan saldo dimuat sebagian (partial reload) saat isian berubah, supaya karyawan tahu sebelum mengajukan.
            'preview' => Inertia::optional(fn () => $this->preview($employee, $request)),
            'urls' => ['index' => route('admin.hr.leave-requests.index'), 'store' => route('admin.hr.leave-requests.store'), 'create' => route('admin.hr.leave-requests.create')],
        ]);
    }

    public function store(StoreLeaveRequest $request): RedirectResponse
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $leave = LeaveRequest::file(
            $employee, LeaveType::whereKey($request->input('leave_type_id'))->firstOrFail(), Carbon::parse($request->input('start_date')), Carbon::parse($request->input('end_date')),
            $request->input('half_day') ?: null, $request->input('reason'), $request->input('contact_phone'),
        );
        foreach ($request->file('attachments', []) as $file) {
            $leave->addMedia($file)->toMediaCollection('attachments');
        }

        return redirect()->route('admin.hr.leave-requests.index')->with('success', 'Pengajuan cuti terkirim.');
    }

    public function approve(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']], [], ['note' => 'catatan']);
        $leaveRequest->approve($request->user(), $data['note'] ?? null);

        return back()->with('success', 'Pengajuan disetujui.');
    }

    public function reject(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']], [], ['note' => 'alasan penolakan']);
        $leaveRequest->reject($request->user(), $data['note']);

        return back()->with('success', 'Pengajuan ditolak.');
    }

    public function cancel(Request $request, LeaveRequest $leaveRequest): RedirectResponse
    {
        $leaveRequest->cancel($request->user());

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function attachment(LeaveRequest $leaveRequest, int $attachment): BinaryFileResponse
    {
        $media = $leaveRequest->media()->where('collection_name', 'attachments')->findOrFail($attachment);

        return response()->file($media->getPath(), ['Content-Disposition' => 'inline; filename="'.addslashes($media->file_name).'"']);
    }

    /** @return array<string, string|null> */
    private function actions(LeaveRequest $r, User $user): array
    {
        $decide = $r->canDecideBy($user);

        return [
            'approve_url' => $decide ? route('admin.hr.leave-requests.approve', $r) : null,
            'reject_url' => $decide ? route('admin.hr.leave-requests.reject', $r) : null,
            'cancel_url' => $r->canCancelBy($user) ? route('admin.hr.leave-requests.cancel', $r) : null,
        ];
    }

    /** @return array{days: float, balance: float|null, problem: string|null, attachment_required: bool}|null */
    private function preview(Employee $employee, Request $request): ?array
    {
        $type = LeaveType::whereKey($request->query('leave_type_id'))->first();
        $from = $this->date($request->query('start_date'));
        $to = $this->date($request->query('end_date'));
        if (! $type || ! $from || ! $to) {
            return null;
        }
        $half = $request->string('half_day')->toString() ?: null;

        return [
            'days' => LeaveRequest::countDays($employee, $type, $from, $to, $half),
            'balance' => $type->uses_balance ? LeaveLedger::available($employee, $type, $from) : null,
            'problem' => LeaveRequest::problem($employee, $type, $from, $to, $half),
            'attachment_required' => $type->attachment_after_days !== null && LeaveRequest::countDays($employee, $type, $from, $to, null) > $type->attachment_after_days,
        ];
    }

    private function date(mixed $value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }
}
