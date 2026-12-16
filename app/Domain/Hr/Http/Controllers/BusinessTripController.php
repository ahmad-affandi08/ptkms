<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Hr\Http\Requests\BusinessTripRequest;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\BusinessTripDay;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\TripSettings;
use App\Domain\Sales\Models\SalesOrder;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Models\User;
use App\Support\Biz;
use App\Support\ChromePdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\File;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\HeaderUtils;

class BusinessTripController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('admin/hr/business-trips/index', [
            'table' => Table::make(BusinessTrip::visibleTo($user)->with(['employee', 'days']), $request)
                ->search(['number', 'employee.full_name', 'origin_city', 'so_number', 'days.city', 'days.customer'])
                ->sortable(['depart_on', 'total_advance', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $q->where('status', $v))
                ->filter('scope', fn (Builder $q, $v) => match ($v) {
                    'mine' => $q->whereHas('employee', fn (Builder $e) => $e->where('user_id', $user->id)),
                    'to_decide' => $q->where(fn (Builder $w) => $w->where(fn (Builder $a) => $a->where('status', 'pending_1')->where('approver1_id', $user->id))
                        ->orWhere(fn (Builder $b) => $b->where('status', 'pending_2')->where('approver2_id', $user->id))),
                    'to_pay' => $q->where('status', 'approved')->whereNull('finance_voucher_id'),
                    'to_review' => $q->where('settlement_status', 'submitted'),
                    'to_settle' => $q->where('status', 'approved')->whereHas('employee', fn (Builder $e) => $e->where('user_id', $user->id))->where(fn (Builder $s) => $s->whereNull('settlement_status')->orWhere('settlement_status', 'draft'))->whereDate('return_on', '<=', Biz::today()->toDateString()),
                    default => $q,
                })
                ->map(fn (BusinessTrip $t) => [
                    'id' => $t->id, 'number' => $t->number, 'url' => route('admin.hr.business-trips.show', $t), 'employee' => $t->employee->full_name,
                    'destination' => $t->days->pluck('city')->unique()->implode(', '), 'depart_on' => $t->depart_on->toDateString(), 'return_on' => $t->return_on->toDateString(),
                    'total' => $t->total_advance, 'status' => $t->status,
                    'waiting_for' => $this->waitingFor($t),
                ]),
            'filterOptions' => [
                'status' => BusinessTrip::STATUSES,
                'scope' => ['mine' => 'Milik saya', 'to_decide' => 'Menunggu keputusan saya', 'to_settle' => 'Perlu pertanggungjawaban saya', ...($user->can('perjalanan.cairkan') ? ['to_pay' => 'Menunggu pencairan', 'to_review' => 'Pertanggungjawaban menunggu verifikasi'] : [])],
            ],
            'urls' => ['create' => Staff::of($user) ? route('admin.hr.business-trips.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $employee = Staff::of($this->user($request)) ?? abort(403);

        return Inertia::render('admin/hr/business-trips/form', $this->formProps($request, $employee, null));
    }

    public function edit(Request $request, BusinessTrip $businessTrip): Response
    {
        $user = $this->user($request);
        abort_unless($businessTrip->canEditBy($user), 403);

        return Inertia::render('admin/hr/business-trips/form', $this->formProps($request, Staff::of($user) ?? abort(403), $businessTrip));
    }

    public function store(BusinessTripRequest $request): RedirectResponse
    {
        $user = $this->user($request);
        $trip = BusinessTrip::store(Staff::of($user) ?? abort(403), $request->trip(), $request->tripDays());

        return $this->afterSave($request, $trip, $user);
    }

    public function update(BusinessTripRequest $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $user = $this->user($request);
        $trip = BusinessTrip::store(Staff::of($user) ?? abort(403), $request->trip(), $request->tripDays(), $businessTrip);

        return $this->afterSave($request, $trip, $user);
    }

    public function show(Request $request, BusinessTrip $businessTrip): Response
    {
        $user = $this->user($request);
        $t = $businessTrip->load(['employee.department', 'days', 'approver1', 'approver2', 'rejecter', 'salesOrder.customer', 'voucher']);
        $totals = $t->costTotals();
        $own = $t->employee->user_id === $user->id;
        $decide = $t->canDecideBy($user);

        return Inertia::render('admin/hr/business-trips/show', [
            'trip' => [
                'id' => $t->id, 'number' => $t->number, 'status' => $t->status, 'employee' => $t->employee->full_name, 'job_title' => $t->employee->job_title, 'department' => $t->employee->department?->name,
                'origin_city' => $t->origin_city, 'requested_on' => $t->requested_on->toDateString(), 'depart_on' => $t->depart_on->toDateString(), 'return_on' => $t->return_on->toDateString(),
                'span_days' => BusinessTrip::spanDays($t->depart_on, $t->return_on),
                'divisions' => array_map(fn (string $k) => $k === 'other' && $t->division_other ? "Lain-lain ($t->division_other)" : (BusinessTrip::DIVISIONS[$k] ?? $k), (array) $t->divisions),
                'types' => array_map(fn ($k) => (int) $k === 9 && $t->type_other ? "Lain-lain ($t->type_other)" : (BusinessTrip::TYPES[(int) $k] ?? (string) $k), (array) $t->types),
                'so_number' => $t->so_number ?: $t->salesOrder?->number, 'so_url' => $t->salesOrder && $user->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'pengiriman.kelola', 'faktur.kelola']) ? route('admin.sales.sales-orders.show', $t->salesOrder) : null,
                'customer' => $t->salesOrder?->customer?->name,
                'transport' => array_map(fn (string $k) => BusinessTrip::TRANSPORTS[$k] ?? $k, (array) $t->transport),
                'ticket_destination' => $t->ticket_destination, 'go_date' => $t->go_date?->toDateString(), 'go_time' => $t->go_time, 'back_date' => $t->back_date?->toDateString(), 'back_time' => $t->back_time, 'baggage_kg' => $t->baggage_kg,
                'hotel_nights' => $t->hotel_nights, 'hotel_rate' => $t->hotel_rate, 'hotel_by_office' => $t->hotel_by_office, 'hotel_note' => $t->hotel_note,
                'meal_days' => $t->meal_days, 'meal_rate' => $t->meal_rate,
                'days_total' => $t->days_total, 'hotel_total' => $t->hotel_total, 'meal_total' => $t->meal_total, 'total_advance' => $t->total_advance, 'cost_totals' => $totals,
                'pay_method' => BusinessTrip::PAY_METHODS[$t->pay_method] ?? $t->pay_method, 'bank_name' => $t->bank_name, 'account_name' => $t->account_name,
                // Nomor rekening hanya untuk pemilik, Keuangan yang mencairkan, dan pemegang lihat-semua.
                'account_no' => ($own || $user->canAny(['perjalanan.cairkan', 'perjalanan.lihat-semua'])) ? $t->account_no : null,
                'notes' => $t->notes,
                'days' => $t->days->map(fn (BusinessTripDay $d) => [
                    'date' => $d->date->toDateString(), 'city' => $d->city, 'customer' => $d->customer, 'device' => $d->device, 'purpose' => $d->purpose, 'other_label' => $d->other_label,
                    ...collect(array_keys(BusinessTripDay::COSTS))->mapWithKeys(fn (string $c) => [$c => (float) $d->getAttribute($c)])->all(), 'total' => $d->total(),
                    'actual' => $t->settlement_status ? [...collect(BusinessTripDay::actualColumns())->mapWithKeys(fn (string $c) => [$c => (float) $d->getAttribute($c)])->all(), 'total' => $d->actualTotal(), 'other_label' => $d->act_other_label] : null,
                ])->all(),
                'settlement' => $t->status === 'approved' ? [
                    'status' => $t->settlement_status, 'label' => $t->settlement_status ? BusinessTrip::SETTLEMENT_STATUSES[$t->settlement_status] : 'Belum diisi',
                    'actual_total' => $t->actual_total, 'actual_days_total' => $t->actual_days_total, 'actual_hotel' => $t->actual_hotel, 'actual_meal' => $t->actual_meal, 'balance' => $t->settlement_balance,
                    'note' => $t->settlement_note, 'review_note' => $t->settlement_review_note, 'submitted_at' => $t->settlement_submitted_at?->toIso8601String(), 'reviewed_at' => $t->settlement_reviewed_at?->toIso8601String(),
                    'reviewer' => $t->settlement_reviewed_by ? User::find($t->settlement_reviewed_by)?->name : null,
                    'receipts' => $t->canSeeReceiptsBy($user) ? $t->receiptList(false) : [],
                    'voucher' => $t->settlement_voucher_id ? $this->voucherInfo($t->settlement_voucher_id, $user) : null,
                ] : null,
                'approvers' => [
                    ['name' => $t->approver1?->name, 'at' => $t->step1_at?->toIso8601String(), 'note' => $t->step1_note, 'state' => $this->stepState($t, 1)],
                    ...($t->approver2_id ? [['name' => $t->approver2?->name, 'at' => $t->step2_at?->toIso8601String(), 'note' => $t->step2_note, 'state' => $this->stepState($t, 2)]] : []),
                ],
                'rejected' => $t->status === 'rejected' ? ['by' => $t->rejecter?->name, 'at' => $t->rejected_at?->toIso8601String(), 'note' => $t->reject_note] : null,
                'submitted_at' => $t->submitted_at?->toIso8601String(),
                // Tautan ke voucher hanya bila pengguna boleh membukanya (pembuatnya, atau pemegang akses voucher penuh).
                'voucher' => $t->voucher ? ['no' => $t->voucher->voucher_no, 'status' => $t->voucher->status, 'url' => $t->voucher->maker_id === $user->id || $user->seesAllVouchers() ? route('admin.accounting.finance-vouchers.show', $t->voucher) : null] : null,
            ],
            'status_labels' => BusinessTrip::STATUSES,
            'can' => [
                'edit' => $t->canEditBy($user), 'decide' => $decide, 'cancel' => $t->canCancelBy($user), 'voucher' => $t->canVoucherBy($user), 'submit' => $t->canEditBy($user) && $t->approver1_id !== null,
                'settle' => $t->canSettleBy($user), 'review_settlement' => $t->canReviewSettlementBy($user), 'settlement_voucher' => $t->canSettlementVoucherBy($user),
            ],
            'urls' => [
                'index' => route('admin.hr.business-trips.index'), 'edit' => route('admin.hr.business-trips.edit', $t), 'pdf' => route('admin.hr.business-trips.pdf', $t),
                'submit' => route('admin.hr.business-trips.submit', $t), 'approve' => route('admin.hr.business-trips.approve', $t), 'reject' => route('admin.hr.business-trips.reject', $t),
                'cancel' => route('admin.hr.business-trips.cancel', $t), 'voucher' => route('admin.hr.business-trips.voucher', $t),
                'settlement' => route('admin.hr.business-trips.settlement.edit', $t), 'settlement_approve' => route('admin.hr.business-trips.settlement.approve', $t),
                'settlement_reject' => route('admin.hr.business-trips.settlement.reject', $t), 'settlement_voucher' => route('admin.hr.business-trips.settlement.voucher', $t),
            ],
        ]);
    }

    public function submit(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $businessTrip->submit($this->user($request));

        return back()->with('success', 'Pengajuan dikirim ke atasan.');
    }

    public function approve(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']], [], ['note' => 'catatan']);
        $businessTrip->approve($this->user($request), $data['note'] ?? null);

        return back()->with('success', 'Perjalanan dinas disetujui.');
    }

    public function reject(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'alasan penolakan']);
        $businessTrip->reject($this->user($request), $data['note']);

        return back()->with('success', 'Perjalanan dinas ditolak.');
    }

    public function cancel(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $businessTrip->cancel($this->user($request));

        return back()->with('success', 'Pengajuan dibatalkan.');
    }

    public function voucher(Request $request, BusinessTrip $businessTrip): RedirectResponse
    {
        $voucher = $businessTrip->createVoucher($this->user($request));

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher uang muka dibuat (draf). Ajukan untuk diperiksa dan ditandatangani.');
    }

    /** Formulir perjalanan dinas dalam PDF A4 hitam putih (susunan 001/HR/Form/2025). */
    public function pdf(Request $request, BusinessTrip $businessTrip): HttpResponse
    {
        $user = $this->user($request);
        $t = $businessTrip->load(['employee.department', 'days', 'approver1', 'approver2', 'salesOrder']);
        abort_if($t->status === 'draft' && ! $t->canEditBy($user), 404);

        $html = view('pdf.business-trip', [
            'trip' => $t, 'company' => Setting::get(), 'title' => 'FORM PENGAJUAN PERJALANAN DINAS', 'totals' => $t->costTotals(),
            'span' => BusinessTrip::spanDays($t->depart_on, $t->return_on), 'showAccount' => $t->employee->user_id === $user->id || $user->canAny(['perjalanan.cairkan', 'perjalanan.lihat-semua']),
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(resource_path('report/logo.png'))),
        ])->render();
        $name = 'Perjalanan Dinas '.str_replace('/', '-', $t->number ?? 'draf')." {$t->employee->full_name}.pdf";
        $disposition = HeaderUtils::makeDisposition($request->boolean('download') ? HeaderUtils::DISPOSITION_ATTACHMENT : HeaderUtils::DISPOSITION_INLINE, $name, preg_replace('/[^\x20-\x7e]/', '_', $name) ?? 'perjalanan-dinas.pdf');

        return response(ChromePdf::render($html), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => $disposition, 'Cache-Control' => 'private, no-store']);
    }

    // --- Pembantu -----------------------------------------------------------------------------------------------

    /** @return array{no: string, status: string, url: string|null}|null */
    private function voucherInfo(int $id, User $user): ?array
    {
        $v = FinanceVoucher::find($id);

        return $v ? ['no' => $v->voucher_no, 'status' => $v->status, 'url' => $v->maker_id === $user->id || $user->seesAllVouchers() ? route('admin.accounting.finance-vouchers.show', $v) : null] : null;
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }

    private function afterSave(BusinessTripRequest $request, BusinessTrip $trip, User $user): RedirectResponse
    {
        if ($request->input('action') === 'submit') {
            $trip->submit($user);

            return redirect()->route('admin.hr.business-trips.show', $trip)->with('success', 'Pengajuan dikirim ke atasan.');
        }

        return redirect()->route('admin.hr.business-trips.show', $trip)->with('success', 'Draf tersimpan.');
    }

    private function waitingFor(BusinessTrip $t): ?string
    {
        return match ($t->status) {
            'pending_1' => $t->approver1?->name,
            'pending_2' => $t->approver2?->name,
            'approved' => $t->finance_voucher_id ? null : 'Keuangan (uang muka)',
            default => null,
        };
    }

    private function stepState(BusinessTrip $t, int $step): string
    {
        $at = $step === 1 ? $t->step1_at : $t->step2_at;

        return match (true) {
            (bool) $at => 'done',
            $t->status === 'rejected' => 'stopped',
            $t->status === 'cancelled' => 'stopped',
            ($step === 1 && $t->status === 'pending_1') || ($step === 2 && $t->status === 'pending_2') => 'waiting',
            default => 'idle',
        };
    }

    /**
     * Dipakai juga oleh aplikasi mobile (Mobile\DinasController) supaya pilihan dan nilai awalnya sama dengan di desktop.
     *
     * @return array<string, mixed>
     */
    public function formProps(Request $request, Employee $employee, ?BusinessTrip $trip): array
    {
        $user = $this->user($request);
        [$first, $second] = BusinessTrip::defaultApprovers($employee);
        $last = BusinessTrip::where('employee_id', $employee->id)->latest('id')->first();
        $meal = (int) TripSettings::get('meal_rate');
        $iso = fn ($d) => $d?->toDateString() ?? '';

        $values = $trip ? [
            'depart_on' => $iso($trip->depart_on), 'return_on' => $iso($trip->return_on), 'origin_city' => $trip->origin_city, 'divisions' => (array) $trip->divisions, 'division_other' => $trip->division_other ?? '',
            'types' => array_map('intval', (array) $trip->types), 'type_other' => $trip->type_other ?? '', 'sales_order_id' => $trip->sales_order_id ? (string) $trip->sales_order_id : '', 'so_number' => $trip->so_number ?? '',
            'transport' => (array) $trip->transport, 'ticket_destination' => $trip->ticket_destination ?? '', 'go_date' => $iso($trip->go_date), 'go_time' => $trip->go_time ?? '', 'back_date' => $iso($trip->back_date),
            'back_time' => $trip->back_time ?? '', 'baggage_kg' => $trip->baggage_kg ?? '', 'hotel_nights' => $trip->hotel_nights, 'hotel_rate' => $trip->hotel_rate, 'hotel_by_office' => $trip->hotel_by_office,
            'hotel_note' => $trip->hotel_note ?? '', 'meal_days' => $trip->meal_days, 'meal_rate' => $trip->meal_rate, 'pay_method' => $trip->pay_method, 'bank_name' => $trip->bank_name ?? '',
            'account_name' => $trip->account_name ?? '', 'account_no' => $trip->account_no ?? '', 'notes' => $trip->notes ?? '',
            'approver1_id' => $trip->approver1_id ? (string) $trip->approver1_id : '', 'approver2_id' => $trip->approver2_id ? (string) $trip->approver2_id : '',
            'days' => $trip->days()->get()->map(fn (BusinessTripDay $d) => [
                'date' => $iso($d->date), 'city' => $d->city, 'customer' => $d->customer ?? '', 'device' => $d->device ?? '', 'purpose' => $d->purpose ?? '', 'other_label' => $d->other_label ?? '',
                ...collect(array_keys(BusinessTripDay::COSTS))->mapWithKeys(fn (string $c) => [$c => (float) $d->getAttribute($c)])->all(),
            ])->all(),
        ] : [
            'depart_on' => '', 'return_on' => '', 'origin_city' => $last ? $last->origin_city : '', 'divisions' => [], 'division_other' => '', 'types' => [], 'type_other' => '', 'sales_order_id' => '', 'so_number' => '',
            'transport' => [], 'ticket_destination' => '', 'go_date' => '', 'go_time' => '', 'back_date' => '', 'back_time' => '', 'baggage_kg' => '', 'hotel_nights' => 0, 'hotel_rate' => 0, 'hotel_by_office' => false,
            'hotel_note' => '', 'meal_days' => 0, 'meal_rate' => $meal, 'pay_method' => 'transfer',
            // Rekening bawaan: dari data karyawan sendiri (pemilik data), supaya tidak diketik ulang setiap kali.
            'bank_name' => $employee->bank_name ?? '', 'account_name' => $employee->bank_account_name ?: $employee->full_name, 'account_no' => $employee->bank_account_no ?? '',
            'notes' => '', 'approver1_id' => $first ? (string) $first : '', 'approver2_id' => $second ? (string) $second : '', 'days' => [],
        ];

        return [
            'trip' => $trip ? ['id' => $trip->id, 'number' => $trip->number, 'status' => $trip->status, 'reject_note' => $trip->reject_note] : null,
            'values' => $values,
            'employee' => ['name' => $employee->full_name, 'job_title' => $employee->job_title],
            'options' => [
                'divisions' => BusinessTrip::DIVISIONS, 'types' => BusinessTrip::TYPES, 'transports' => BusinessTrip::TRANSPORTS, 'pay_methods' => BusinessTrip::PAY_METHODS,
                'so_required_types' => BusinessTrip::SO_REQUIRED_TYPES, 'costs' => BusinessTripDay::COSTS,
                'approvers' => BusinessTrip::approverOptions()->whereKeyNot($user->id)->pluck('name', 'id')->all(),
                'orders' => SalesOrder::visibleTo($user)->with('customer')->whereNotIn('status', ['cancelled'])->latest('id')->limit(300)->get()
                    ->mapWithKeys(fn (SalesOrder $o) => [(string) $o->id => "{$o->number} · {$o->customer?->name}"])->all(),
            ],
            'rules' => ['meal_rate' => $meal, 'hotel_cap' => (int) TripSettings::get('hotel_cap'), 'max_days' => (int) TripSettings::get('max_days'), 'back_days' => (int) TripSettings::get('back_days')],
            'urls' => [
                'index' => route('admin.hr.business-trips.index'),
                'save' => $trip ? route('admin.hr.business-trips.update', $trip) : route('admin.hr.business-trips.store'),
            ],
        ];
    }
}
