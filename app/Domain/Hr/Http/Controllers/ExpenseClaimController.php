<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Daftar klaim biaya di back office: atasan/SDM memutuskan, Keuangan membuat voucher pembayaran. Pengajuan dilakukan dari aplikasi mobile (foto bukti). */
class ExpenseClaimController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $this->user($request);

        return Inertia::render('admin/hr/expense-claims/index', [
            'table' => Table::make(ExpenseClaim::visibleTo($user)->with(['employee', 'voucher', 'media']), $request)
                ->search(['employee.full_name', 'number', 'description'])
                ->sortable(['spent_on', 'amount', 'id'])->defaultSort('id', 'desc')
                ->filter('status', fn (Builder $q, $v) => $q->where('status', $v))
                ->filter('category', fn (Builder $q, $v) => $q->where('category', $v))
                ->map(fn (ExpenseClaim $c) => [
                    'id' => $c->id, 'number' => $c->number, 'date' => $c->spent_on->toDateString(), 'employee' => $c->employee->full_name,
                    'category' => $c->categoryLabel(), 'description' => $c->description, 'amount' => $c->amount,
                    'status' => $c->status, 'note' => $c->decision_note, 'payment' => $c->paymentLabel(),
                    'receipts' => $c->canSeeReceiptsBy($user) ? $c->receiptList() : [],
                    'voucher_show_url' => $c->finance_voucher_id && $user->can('klaim.cairkan') ? route('admin.accounting.finance-vouchers.show', $c->finance_voucher_id) : null,
                    'approve_url' => $c->canDecideBy($user) ? route('admin.hr.expense-claims.approve', $c) : null,
                    'reject_url' => $c->canDecideBy($user) ? route('admin.hr.expense-claims.reject', $c) : null,
                    'cancel_url' => $c->canCancelBy($user) ? route('admin.hr.expense-claims.cancel', $c) : null,
                    'voucher_url' => $c->canVoucherBy($user) ? route('admin.hr.expense-claims.voucher', $c) : null,
                ]),
            'filterOptions' => ['status' => ExpenseClaim::STATUSES, 'category' => array_map(fn (array $c) => $c[0], ExpenseClaim::CATEGORIES)],
        ]);
    }

    public function approve(Request $request, ExpenseClaim $expenseClaim): RedirectResponse
    {
        $expenseClaim->approve($this->user($request));

        return back()->with('success', 'Klaim disetujui.');
    }

    public function reject(Request $request, ExpenseClaim $expenseClaim): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:500']], [], ['note' => 'alasan penolakan']);
        $expenseClaim->reject($this->user($request), $data['note']);

        return back()->with('success', 'Klaim ditolak.');
    }

    public function cancel(Request $request, ExpenseClaim $expenseClaim): RedirectResponse
    {
        $expenseClaim->cancel($this->user($request));

        return back()->with('success', 'Klaim dibatalkan.');
    }

    public function voucher(Request $request, ExpenseClaim $expenseClaim): RedirectResponse
    {
        $voucher = $expenseClaim->createVoucher($this->user($request));

        return redirect()->route('admin.accounting.finance-vouchers.show', $voucher)->with('success', 'Voucher pembayaran dibuat (draf).');
    }

    public function receipt(Request $request, ExpenseClaim $expenseClaim, int $media): BinaryFileResponse
    {
        abort_unless($expenseClaim->canSeeReceiptsBy($this->user($request)), 403);
        $file = $expenseClaim->media()->where('collection_name', 'receipts')->findOrFail($media);

        return response()->file($file->getPath(), ['Content-Disposition' => 'inline; filename="'.addslashes($file->file_name).'"', 'Cache-Control' => 'private, no-store']);
    }

    private function user(Request $request): User
    {
        return $request->user() ?? abort(403);
    }
}
