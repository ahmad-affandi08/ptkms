<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Http\Requests\StoreAttendanceCorrectionRequest;
use App\Domain\Hr\Http\Requests\StoreEmployeeLoanRequest;
use App\Domain\Hr\Http\Requests\StoreExpenseClaimRequest;
use App\Domain\Hr\Http\Requests\StoreLeaveRequest;
use App\Domain\Hr\Http\Requests\StoreOvertimeRequest;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\HrSettings;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\Workdays;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\MediaLibrary\MediaCollections\Models\Media;

/** Pengajuan cuti, lembur, dan koreksi absensi milik karyawan itu sendiri; aturan dan otorisasinya memakai ulang model dan FormRequest SDM. */
class AjuanController extends Controller
{
    /** Nilai `?buat=` dari layar lain → segmen form yang dibuka. */
    private const OPEN = ['cuti' => 'leave', 'lembur' => 'overtime', 'koreksi' => 'correction', 'klaim' => 'claim', 'pinjaman' => 'loan'];

    public function index(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $kind = in_array($request->query('kind'), AjuanFeed::KINDS, true) ? (string) $request->query('kind') : 'all';
        $limit = min(AjuanFeed::MAX, max(AjuanFeed::PAGE, (int) $request->query('limit', AjuanFeed::PAGE)));
        $window = (int) HrSettings::get('correction_window_days');
        $buat = $request->query('buat');

        return Inertia::render('admin/m/ajuan/index', [
            'kind' => $kind,
            'limit' => $limit,
            'feed' => AjuanFeed::for($employee, $kind, $limit),
            'leave' => $this->leaveCard($employee),
            'open' => is_string($buat) ? (self::OPEN[$buat] ?? null) : null,
            'form' => [
                'types' => LeaveType::forGender($employee->gender)->get()->map(fn (LeaveType $t) => [
                    'value' => (string) $t->id, 'label' => $t->name, 'basis' => $t->basis, 'calendar' => $t->counts_calendar_days,
                ])->all(),
                'phone' => (string) $employee->phone,
                'loan' => $this->loanForm($employee),
                'claim' => [
                    'categories' => array_map(fn (string $k) => ['value' => $k, 'label' => ExpenseClaim::CATEGORIES[$k][0]], array_keys(ExpenseClaim::CATEGORIES)),
                    'min' => Biz::today()->subDays(ExpenseClaim::BACK_DAYS)->toDateString(), 'max_receipts' => ExpenseClaim::MAX_RECEIPTS,
                ],
                'today' => Biz::today()->toDateString(),
                'correction' => ['min' => Biz::today()->subDays($window)->toDateString(), 'days' => $window],
                // Penerima pengajuan: atasan langsung yang punya akun; bila tidak ada, SDM.
                'approver' => $employee->manager?->user_id ? $employee->manager->full_name : null,
            ],
            'urls' => [
                'index' => route('admin.mobile.ajuan.index'),
                'leave_store' => route('admin.mobile.ajuan.leave.store'), 'overtime_store' => route('admin.mobile.ajuan.overtime.store'), 'correction_store' => route('admin.mobile.ajuan.correction.store'), 'claim_store' => route('admin.mobile.ajuan.claim.store'), 'loan_store' => route('admin.mobile.ajuan.loan.store'),
                'leave_preview' => route('admin.mobile.ajuan.leave.preview'), 'overtime_preview' => route('admin.mobile.ajuan.overtime.preview'),
                'trip_create' => route('admin.hr.business-trips.create'),
            ],
        ]);
    }

    public function show(Request $request, string $kind, int $id): Response
    {
        $user = $request->user() ?? abort(403);
        $record = $this->find(Staff::of($user) ?? abort(403), $kind, $id);

        return Inertia::render('admin/m/ajuan/show', [
            'kind' => $kind,
            ...match (true) {
                $record instanceof LeaveRequest => $this->leaveDetail($record, $user),
                $record instanceof OvertimeRequest => $this->overtimeDetail($record, $user),
                $record instanceof ExpenseClaim => $this->claimDetail($record, $user),
                $record instanceof EmployeeLoan => $this->loanDetail($record, $user),
                default => $this->correctionDetail($record),
            },
            'urls' => ['index' => route('admin.mobile.ajuan.index')],
        ]);
    }

    public function storeLeave(StoreLeaveRequest $request): RedirectResponse
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $leave = LeaveRequest::file(
            $employee, LeaveType::whereKey($request->input('leave_type_id'))->firstOrFail(), Carbon::parse($request->input('start_date')), Carbon::parse($request->input('end_date')),
            $request->input('half_day') ?: null, $request->input('reason'), $request->input('contact_phone'),
        );
        foreach ($request->file('attachments', []) as $file) {
            $leave->addMedia($file)->toMediaCollection('attachments');
        }

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Pengajuan cuti terkirim.');
    }

    public function storeOvertime(StoreOvertimeRequest $request): RedirectResponse
    {
        OvertimeRequest::file(
            Staff::of($request->user()) ?? abort(403), Carbon::parse($request->input('date')), $request->input('start_time'), $request->input('end_time'), $request->input('reason'),
        );

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Pengajuan lembur terkirim.');
    }

    public function storeCorrection(StoreAttendanceCorrectionRequest $request): RedirectResponse
    {
        AttendanceCorrection::file($request->target()->load('manager.user'), $request->safe()->only(['date', 'clock_in', 'clock_out', 'reason']));

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Koreksi absen diajukan.');
    }

    public function storeClaim(StoreExpenseClaimRequest $request): RedirectResponse
    {
        ExpenseClaim::file(
            Staff::of($request->user()) ?? abort(403), Carbon::parse($request->input('spent_on')), $request->input('category'), (float) $request->input('amount'),
            trim($request->input('description')), array_values($request->file('receipts', [])),
        );

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Klaim terkirim.');
    }

    public function storeLoan(StoreEmployeeLoanRequest $request): RedirectResponse
    {
        EmployeeLoan::file(
            Staff::of($request->user()) ?? abort(403), (float) $request->input('amount'), (int) $request->input('installments'), trim($request->input('reason')),
        );

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Pengajuan pinjaman terkirim.');
    }

    public function cancel(Request $request, string $kind, int $id): RedirectResponse
    {
        $user = $request->user() ?? abort(403);
        $record = $this->find(Staff::of($user) ?? abort(403), $kind, $id);

        $record instanceof AttendanceCorrection ? $record->cancel() : $record->cancel($user);

        return redirect()->route('admin.mobile.ajuan.index')->with('success', 'Pengajuan dibatalkan.');
    }

    /** Hitungan hari, saldo, dan masalah cuti sebelum dikirim (logika yang sama dengan form desktop), plus jalur hari untuk tampilan. */
    public function leavePreview(Request $request): JsonResponse
    {
        $employee = Staff::of($request->user()) ?? abort(403);
        $preview = LeaveRequest::preview($employee, $request->query('leave_type_id'), $request->query('start_date'), $request->query('end_date'), $request->query('half_day'));
        $type = LeaveType::whereKey($request->query('leave_type_id'))->first();
        $from = $this->date($request->query('start_date'));
        $to = $this->date($request->query('end_date'));

        $strip = [];
        if ($preview && $type && $from && $to && $to->gte($from)) {
            $last = $from->copy()->addDays(6)->min($to);
            $holidays = Holiday::between($from, $last);
            for ($day = $from->copy(); $day->lte($last); $day->addDay()) {
                $strip[] = ['date' => $day->toDateString(), 'on' => $type->counts_calendar_days || Workdays::isWorkdayFor($employee, $day, $holidays)];
            }
        }

        return response()->json(['preview' => $preview, 'strip' => $strip, 'span' => $from && $to && $to->gte($from) ? (int) $from->diffInDays($to) + 1 : 0]);
    }

    public function overtimePreview(Request $request): JsonResponse
    {
        $employee = Staff::of($request->user()) ?? abort(403);

        return response()->json(['preview' => OvertimeRequest::preview($employee, $request->query('date'), $request->query('start_time'), $request->query('end_time'))]);
    }

    // --- Pembantu -----------------------------------------------------------------------------------------------

    private function find(Employee $employee, string $kind, int $id): LeaveRequest|OvertimeRequest|AttendanceCorrection|ExpenseClaim|EmployeeLoan
    {
        return match ($kind) {
            'leave' => LeaveRequest::where('employee_id', $employee->id)->with('type')->findOrFail($id),
            'overtime' => OvertimeRequest::where('employee_id', $employee->id)->with('decider')->findOrFail($id),
            'correction' => AttendanceCorrection::where('employee_id', $employee->id)->with('decider')->findOrFail($id),
            'loan' => EmployeeLoan::where('employee_id', $employee->id)->with(['decider', 'voucher', 'repayments.run', 'skips'])->findOrFail($id),
            'claim' => ExpenseClaim::where('employee_id', $employee->id)->with(['decider', 'voucher'])->findOrFail($id),
            default => abort(404),
        };
    }

    /**
     * Sisa cuti tahunan terhadap hak tahun berjalan; null bila jenis cuti tahunan tidak ada.
     *
     * @return array{remaining: float, total: float|null, until: string|null}|null
     */
    private function leaveCard(Employee $employee): ?array
    {
        $type = LeaveLedger::annualType();
        if (! $type) {
            return null;
        }
        $remaining = LeaveLedger::available($employee, $type);
        $today = Biz::today();
        // Hak terbaru yang masih berlaku = jatah tahun ini; sisa tahun lalu yang belum hangus ikut menambah sisa.
        $grant = LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('kind', 'grant')
            ->whereDate('effective_date', '<=', $today)->where(fn ($q) => $q->whereNull('expires_on')->orWhereDate('expires_on', '>=', $today))
            ->orderByDesc('effective_date')->first();

        return ['remaining' => max(0.0, $remaining), 'total' => $grant?->days, 'until' => $grant?->expires_on?->toDateString()];
    }

    private function date(mixed $value): ?Carbon
    {
        return is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) ? Carbon::parse($value) : null;
    }

    private function when(?CarbonInterface $at): ?string
    {
        return $at?->copy()->timezone(Biz::timezone())->translatedFormat('j M Y, H:i');
    }

    /**
     * @param  list<int|null>  $ids
     * @return array<int, string>
     */
    private function names(array $ids): array
    {
        return User::whereIn('id', array_filter($ids))->pluck('name', 'id')->all();
    }

    /** @return array<string, mixed> */
    private function leaveDetail(LeaveRequest $r, User $user): array
    {
        $names = $this->names([$r->manager_id, $r->hr_id]);
        $rejected = $r->status === 'rejected';
        $history = [['label' => 'Diajukan', 'at' => $this->when($r->created_at), 'by' => null, 'note' => null]];
        $r->manager_at && $history[] = ['label' => $rejected && ! $r->hr_at ? 'Ditolak atasan' : 'Disetujui atasan', 'at' => $this->when($r->manager_at), 'by' => $names[(int) $r->manager_id] ?? null, 'note' => $r->manager_note];
        $r->hr_at && $history[] = ['label' => $rejected ? 'Ditolak SDM' : 'Disetujui SDM', 'at' => $this->when($r->hr_at), 'by' => $names[(int) $r->hr_id] ?? null, 'note' => $r->hr_note];
        $r->status === 'cancelled' && $history[] = ['label' => 'Dibatalkan', 'at' => $this->when($r->updated_at), 'by' => null, 'note' => null];

        return [
            'title' => $r->type->name, 'status_label' => LeaveRequest::STATUSES[$r->status] ?? $r->status, ...AjuanFeed::badge(AjuanFeed::leaveStatus($r)),
            'rows' => array_values(array_filter([
                ['Tanggal', $r->period()],
                ['Lama', AjuanFeed::num($r->days).' hari'.($r->half_day ? ($r->half_day === 'am' ? ' (pagi, kerja siang)' : ' (siang, kerja pagi)') : '')],
                $r->reason ? ['Alasan', $r->reason] : null,
                $r->contact_phone ? ['Bisa dihubungi', $r->contact_phone] : null,
            ])),
            'rejection' => $rejected ? ['by' => $names[(int) ($r->hr_id ?: $r->manager_id)] ?? null, 'note' => $r->hr_note ?: $r->manager_note] : null,
            'history' => $history,
            'attachments' => $r->getMedia('attachments')->map(fn (Media $m) => ['id' => $m->id, 'name' => $m->file_name, 'url' => route('admin.hr.leave-requests.attachments.show', [$r, $m->id])])->all(),
            'cancel_url' => $r->canCancelBy($user) ? route('admin.mobile.ajuan.cancel', ['leave', $r->id]) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function overtimeDetail(OvertimeRequest $r, User $user): array
    {
        return [
            'title' => 'Lembur', 'status_label' => OvertimeRequest::STATUSES[$r->status] ?? $r->status, ...AjuanFeed::badge($r->status),
            'rows' => [
                ['Tanggal', $r->date->translatedFormat('l, j F Y')], ['Jam', substr($r->start_time, 0, 5).' – '.substr($r->end_time, 0, 5)],
                ['Lama', AjuanFeed::num($r->hours).' jam'], ['Jenis hari', Overtime::DAY_TYPES[$r->day_type] ?? $r->day_type],
                ['Setara upah', AjuanFeed::num($r->weighted_hours).' jam'], ['Pekerjaan', $r->reason],
            ],
            ...$this->decision($r->status, $r->created_at, $r->decided_at, $r->decider?->name, $r->decision_note, $r->updated_at),
            'attachments' => [],
            'cancel_url' => $r->canCancelBy($user) ? route('admin.mobile.ajuan.cancel', ['overtime', $r->id]) : null,
        ];
    }

    /**
     * Batas dan keadaan pinjaman untuk form: batas jumlah dari upah tetap, dan pinjaman yang masih berjalan (bila ada, form dikunci).
     *
     * @return array<string, mixed>
     */
    private function loanForm(Employee $employee): array
    {
        $employee->loadMissing('compensation.items.component');
        $wage = $employee->compensation ? PayrollCalculator::fixedWage($employee) : 0;
        $open = EmployeeLoan::openFor($employee);

        return [
            'max_amount' => (int) min(EmployeeLoan::MAX_AMOUNT, $wage * EmployeeLoan::WAGE_MULTIPLE), 'min_amount' => (int) EmployeeLoan::MIN_AMOUNT,
            'max_installments' => EmployeeLoan::MAX_INSTALLMENTS, 'has_wage' => $wage > 0,
            'open' => $open ? ['number' => $open->number, 'status' => $open->status === 'pending' ? 'menunggu keputusan' : 'masih dicicil'] : null,
        ];
    }

    /** @return array<string, mixed> */
    private function loanDetail(EmployeeLoan $l, User $user): array
    {
        $stage = $l->stage();
        $label = EmployeeLoan::STAGES[$stage] ?? EmployeeLoan::STATUSES[$stage] ?? $stage;
        $approved = $l->status === 'approved';

        return [
            'title' => 'Pinjaman '.$l->amountLabel(), 'status_label' => $label, ...AjuanFeed::badge(AjuanFeed::loanStatus($l)),
            'rows' => array_values(array_filter([
                ['Nomor', $l->number], ['Jumlah', $l->amountLabel()], ['Cicilan', $l->installments.'× '.Money::rp($l->monthly).' (terakhir menyesuaikan)'], ['Keperluan', $l->reason],
                $approved ? ['Mulai dipotong', $l->startLabel()] : null,
                $approved ? ['Sudah dicicil', $l->repayments->count().' dari '.$l->installments.' · sisa '.Money::rp($l->remaining())] : null,
            ])),
            ...$this->loanHistory($l),
            'attachments' => [],
            'cancel_url' => $l->canCancelBy($user) ? route('admin.mobile.ajuan.cancel', ['loan', $l->id]) : null,
        ];
    }

    /**
     * Riwayat keputusan, lalu tiap cicilan yang terpotong dan tiap penundaan menurut waktunya.
     *
     * @return array{history: list<array<string, mixed>>, rejection: array<string, mixed>|null}
     */
    private function loanHistory(EmployeeLoan $l): array
    {
        $out = $this->decision($l->status, $l->created_at, $l->decided_at, $l->decider?->name, $l->decision_note, $l->updated_at);
        $events = $l->repayments->map(fn ($r) => [$r->created_at, 'Cicilan dipotong '.Money::rp($r->amount), $r->run?->title])
            ->concat($l->skips->map(fn ($k) => [$k->created_at, 'Cicilan ditunda', Carbon::create($k->year, $k->month, 1)->translatedFormat('F Y')]))
            ->sortBy(fn (array $e) => $e[0])
            ->map(fn (array $e) => ['label' => $e[1], 'at' => $this->when($e[0]), 'by' => null, 'note' => $e[2]]);
        $out['history'] = [...$out['history'], ...$events->values()->all()];

        return $out;
    }

    /** @return array<string, mixed> */
    private function claimDetail(ExpenseClaim $c, User $user): array
    {
        $paid = $c->paymentLabel();

        return [
            'title' => 'Klaim '.mb_strtolower($c->categoryLabel()), 'status_label' => $paid ?? (ExpenseClaim::STATUSES[$c->status] ?? $c->status),
            ...AjuanFeed::badge($c->status === 'approved' && $paid === 'Sudah dibayar' ? 'done' : $c->status),
            'rows' => [
                ['Nomor', $c->number], ['Tanggal pengeluaran', $c->spent_on->translatedFormat('l, j F Y')], ['Jumlah', $c->amountLabel()],
                ['Jenis', $c->categoryLabel()], ['Keterangan', $c->description],
            ],
            ...$this->decision($c->status, $c->created_at, $c->decided_at, $c->decider?->name, $c->decision_note, $c->updated_at),
            'attachments' => $c->canSeeReceiptsBy($user) ? $c->receiptList() : [],
            'cancel_url' => $c->canCancelBy($user) ? route('admin.mobile.ajuan.cancel', ['claim', $c->id]) : null,
        ];
    }

    /** @return array<string, mixed> */
    private function correctionDetail(AttendanceCorrection $r): array
    {
        return [
            'title' => 'Koreksi absensi', 'status_label' => AttendanceCorrection::STATUSES[$r->status] ?? $r->status, ...AjuanFeed::badge($r->status),
            'rows' => array_values(array_filter([
                ['Tanggal', $r->date->translatedFormat('l, j F Y')],
                $r->clock_in ? ['Jam masuk', substr($r->clock_in, 0, 5)] : null,
                $r->clock_out ? ['Jam pulang', substr($r->clock_out, 0, 5)] : null,
                ['Alasan', $r->reason],
            ])),
            ...$this->decision($r->status, $r->created_at, $r->decided_at, $r->decider?->name, $r->decision_note, $r->updated_at),
            'attachments' => [],
            'cancel_url' => $r->status === 'pending' ? route('admin.mobile.ajuan.cancel', ['correction', $r->id]) : null,
        ];
    }

    /**
     * Riwayat dan catatan penolakan untuk pengajuan satu keputusan (lembur, koreksi).
     *
     * @return array{history: list<array<string, mixed>>, rejection: array<string, mixed>|null}
     */
    private function decision(string $status, ?CarbonInterface $created, ?CarbonInterface $decidedAt, ?string $by, ?string $note, ?CarbonInterface $updated): array
    {
        $history = [['label' => 'Diajukan', 'at' => $this->when($created), 'by' => null, 'note' => null]];
        $decidedAt && $history[] = ['label' => $status === 'rejected' ? 'Ditolak' : 'Disetujui', 'at' => $this->when($decidedAt), 'by' => $by, 'note' => $note];
        $status === 'cancelled' && $history[] = ['label' => 'Dibatalkan', 'at' => $this->when($updated), 'by' => null, 'note' => null];

        return ['history' => $history, 'rejection' => $status === 'rejected' ? ['by' => $by, 'note' => $note] : null];
    }
}
