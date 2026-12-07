<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\BankReconciliation;
use App\Domain\Accounting\Models\BankStatementLine;
use App\Domain\Accounting\Support\StatementCsv;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Rekonsiliasi bank. Melihat butuh akuntansi.lihat; mengubah butuh akuntansi.jurnal (rute). */
class BankReconciliationController extends Controller
{
    public function index(Request $request): Response
    {
        $accounts = Account::usable()->where('is_bank', true)->get();

        return Inertia::render('admin/accounting/bank-reconciliations/index', [
            'table' => Table::make(BankReconciliation::query()->with('account'), $request)
                ->search(['account.name', 'account.code'])
                ->sortable(['statement_date', 'status'])
                ->defaultSort('statement_date', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('account_id', fn ($q, $v) => $q->where('account_id', $v))
                ->map(fn (BankReconciliation $r) => [
                    'id' => $r->id, 'account' => $r->account->label(), 'statement_date' => $r->statement_date->toDateString(), 'statement_balance' => $r->statement_balance,
                    'status' => $r->status, 'difference' => $r->isDraft() ? $r->difference() : 0.0, 'url' => route('admin.accounting.bank-reconciliations.show', $r),
                ])->get(),
            'filterOptions' => ['status' => ['draft' => 'Berjalan', 'completed' => 'Selesai'], 'account_id' => $accounts->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()],
            'accounts' => $accounts->map(function (Account $a) {
                $last = BankReconciliation::lastCompleted($a->id);

                return [
                    'value' => (string) $a->id, 'label' => $a->label(), 'opening_balance' => $last?->statement_balance, 'last_date' => $last?->statement_date->toDateString(),
                    'has_draft' => BankReconciliation::query()->where('account_id', $a->id)->where('status', 'draft')->exists(),
                ];
            })->values()->all(),
            'can_manage' => (bool) $request->user()?->can('akuntansi.jurnal'),
            'urls' => ['store' => route('admin.accounting.bank-reconciliations.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'account_id' => ['required', 'integer', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
            'statement_date' => ['required', 'date', 'before_or_equal:'.Biz::today()->toDateString()],
            'statement_balance' => ['required', 'numeric', 'min:-9999999999999', 'max:9999999999999'],
            'opening_balance' => ['nullable', 'numeric', 'min:-9999999999999', 'max:9999999999999'],
        ]);
        $account = Account::query()->findOrFail((int) $data['account_id']);
        BankReconciliation::query()->where('account_id', $account->id)->where('status', 'draft')->exists() && throw new DomainException('Masih ada rekonsiliasi yang berjalan untuk akun ini; selesaikan atau hapus dulu.');

        $last = BankReconciliation::lastCompleted($account->id);
        $date = CarbonImmutable::parse($data['statement_date']);
        $last && $date->lte($last->statement_date) && throw new DomainException('Tanggal rekening koran harus setelah rekonsiliasi terakhir ('.$last->statement_date->format('d/m/Y').').');

        $reconciliation = BankReconciliation::create([
            'account_id' => $account->id, 'statement_date' => $date->toDateString(), 'statement_balance' => $data['statement_balance'],
            // Saldo awal berasal dari rekonsiliasi sebelumnya; hanya rekonsiliasi pertama yang boleh mengisinya sendiri.
            'opening_balance' => $last ? $last->statement_balance : (float) ($data['opening_balance'] ?? 0), 'created_by' => $request->user()?->id,
        ]);

        return redirect()->route('admin.accounting.bank-reconciliations.show', $reconciliation);
    }

    public function show(Request $request, BankReconciliation $bankReconciliation): Response
    {
        $r = $bankReconciliation->load('account');
        $candidates = $r->candidates();
        $statement = $r->statementLines()->get();

        return Inertia::render('admin/accounting/bank-reconciliations/show', [
            'reconciliation' => [
                'id' => $r->id, 'account' => $r->account->label(), 'status' => $r->status, 'statement_date' => $r->statement_date->toDateString(),
                'statement_balance' => $r->statement_balance, 'opening_balance' => $r->opening_balance, 'cleared_total' => $r->clearedTotal(), 'reconciled' => $r->reconciledBalance(),
                'difference' => $r->difference(), 'completed_at' => $r->completed_at?->toDateTimeString(),
            ],
            'lines' => array_map(fn (array $l) => $l + ['journal_url' => route('admin.accounting.journals.show', $l['journal_id'])], $candidates),
            'truncated' => count($candidates) >= 500,
            'statement' => $statement->map(fn (BankStatementLine $s) => ['id' => $s->id, 'date' => $s->date->toDateString(), 'description' => $s->description, 'amount' => $s->amount, 'matched' => $s->journal_line_id !== null])->all(),
            'can_manage' => (bool) $request->user()?->can('akuntansi.jurnal') && $r->isDraft(),
            'urls' => [
                'index' => route('admin.accounting.bank-reconciliations.index'), 'toggle' => route('admin.accounting.bank-reconciliations.toggle', $r), 'import' => route('admin.accounting.bank-reconciliations.import', $r),
                'match' => route('admin.accounting.bank-reconciliations.match', $r), 'complete' => route('admin.accounting.bank-reconciliations.complete', $r), 'destroy' => route('admin.accounting.bank-reconciliations.destroy', $r),
            ],
        ]);
    }

    public function toggle(Request $request, BankReconciliation $bankReconciliation): RedirectResponse
    {
        $data = $request->validate(['journal_line_id' => ['required', 'integer'], 'cleared' => ['required', 'boolean']]);
        $bankReconciliation->toggle((int) $data['journal_line_id'], (bool) $data['cleared']);

        return back();
    }

    public function import(Request $request, BankReconciliation $bankReconciliation): RedirectResponse
    {
        $request->validate(['file' => ['required', 'file', 'mimes:csv,txt', 'max:2048']]);
        $bankReconciliation->isDraft() || throw new DomainException('Rekonsiliasi ini sudah selesai.');
        $rows = StatementCsv::parse($request->file('file')->getRealPath());

        $matched = DB::transaction(function () use ($bankReconciliation, $rows) {
            // Impor ulang menggantikan mutasi sebelumnya; baris jurnal yang tadinya dicocokkan otomatis dilepas agar hasilnya tidak ganda.
            $linked = $bankReconciliation->statementLines()->whereNotNull('journal_line_id')->pluck('journal_line_id');
            $bankReconciliation->lines()->whereIn('journal_line_id', $linked)->delete();
            $bankReconciliation->statementLines()->delete();
            foreach ($rows as $row) {
                $bankReconciliation->statementLines()->create($row);
            }

            return $bankReconciliation->autoMatch();
        });

        return back()->with('success', count($rows).' mutasi diimpor, '.$matched.' dicocokkan otomatis.');
    }

    public function match(BankReconciliation $bankReconciliation): RedirectResponse
    {
        return back()->with('success', $bankReconciliation->autoMatch().' mutasi dicocokkan.');
    }

    public function complete(Request $request, BankReconciliation $bankReconciliation): RedirectResponse
    {
        $user = $request->user();
        $user instanceof User || abort(403);
        $bankReconciliation->complete($user);

        return redirect()->route('admin.accounting.bank-reconciliations.index')->with('success', 'Rekonsiliasi selesai.');
    }

    public function destroy(BankReconciliation $bankReconciliation): RedirectResponse
    {
        $bankReconciliation->isDraft() || throw new DomainException('Rekonsiliasi yang sudah selesai tidak bisa dihapus.');
        $bankReconciliation->delete();

        return redirect()->route('admin.accounting.bank-reconciliations.index')->with('success', 'Rekonsiliasi dihapus.');
    }
}
