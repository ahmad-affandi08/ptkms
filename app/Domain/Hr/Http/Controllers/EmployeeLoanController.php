<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar pinjaman karyawan di back office: atasan/SDM memutuskan, Keuangan mencairkan lewat voucher; cicilan dipotong otomatis di penggajian. */
class EmployeeLoanController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('admin/hr/employee-loans/index', [
            'table' => Table::make(EmployeeLoan::visibleTo($user)->with(['employee', 'voucher', 'repayments']), $request)
                ->search(['employee.full_name', 'number', 'reason'])
                ->sortable(['amount', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $q->where('status', $v))
                ->map(fn (EmployeeLoan $l) => [
                    'id' => $l->id, 'number' => $l->number, 'employee' => $l->employee->full_name, 'reason' => $l->reason, 'amount' => $l->amount,
                    'installments' => $l->installments, 'monthly' => $l->monthly, 'paid_count' => $l->repayments->count(), 'remaining' => $l->status === 'approved' ? $l->remaining() : null,
                    'start' => $l->status === 'approved' ? $l->startLabel() : null, 'status' => $l->status, 'stage' => $l->stage(),
                    'stage_label' => EmployeeLoan::STAGES[$l->stage()] ?? EmployeeLoan::STATUSES[$l->stage()] ?? $l->stage(), 'note' => $l->decision_note,
                    'voucher_show_url' => $l->finance_voucher_id && $user->can('pinjaman.cairkan') ? route('admin.accounting.finance-vouchers.show', $l->finance_voucher_id) : null,
                    'approve_url' => $l->canDecideBy($user) ? route('admin.hr.employee-loans.approve', $l) : null,
                    'reject_url' => $l->canDecideBy($user) ? route('admin.hr.employee-loans.reject', $l) : null,
                    'cancel_url' => $l->canCancelBy($user) ? route('admin.hr.employee-loans.cancel', $l) : null,
                    'leaving' => $l->stage() === 'running' && $l->employee->end_date !== null,
                    'postpone_url' => $l->canPostponeBy($user) ? route('admin.hr.employee-loans.postpone', $l) : null,
                    'postpone_label' => ($m = $l->canPostponeBy($user) ? $l->nextDueMonth() : null) ? 'Tunda cicilan '.$m->translatedFormat('F Y') : null,
                    'voucher_url' => $l->canVoucherBy($user) ? route('admin.hr.employee-loans.voucher', $l) : null,
                ]),
            'filterOptions' => ['status' => EmployeeLoan::STATUSES],
        ]);
    }

    public function approve(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $employeeLoan->approve($this->user($request));

        return back()->with('success', 'Pinjaman disetujui. Cicilan mulai dipotong dari gaji '.$employeeLoan->fresh()->startLabel().' setelah Keuangan membuat voucher pencairan.');
    }

    public function reject(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'alasan penolakan']);
        $employeeLoan->reject($this->user($request), $data['note']);

        return back()->with('success', 'Pinjaman ditolak.');
    }

    public function cancel(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $employeeLoan->cancel($this->user($request));

        return back()->with('success', 'Pinjaman dibatalkan.');
    }

    public function postpone(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $month = $employeeLoan->postpone($this->user($request));

        return back()->with('success', 'Cicilan '.$month->translatedFormat('F Y').' ditunda. Bila periodenya sudah dihitung, hitung ulang dulu.');
    }

    public function voucher(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $voucher = $employeeLoan->createVoucher($this->user($request));

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher pencairan dibuat (draf).');
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }
}
