<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Models\BudgetLine;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Anggaran tahunan per akun. Melihat butuh akuntansi.lihat; menyusun dan mengubah butuh anggaran.kelola (rute). */
class BudgetController extends Controller
{
    public function index(Request $request): Response
    {
        $types = Account::query()->pluck('type', 'id');
        $totals = BudgetLine::query()->selectRaw('budget_id, account_id, SUM(amount) as amount')->groupBy('budget_id', 'account_id')->get()->groupBy('budget_id');

        return Inertia::render('admin/accounting/budgets/index', [
            'budgets' => Budget::query()->orderByDesc('year')->get()->map(function (Budget $b) use ($totals, $types) {
                $rows = $totals[$b->id] ?? collect();
                $sum = fn (array $kinds) => round((float) $rows->filter(fn ($r) => in_array($types[$r->account_id] ?? null, $kinds, true))->sum('amount'), 2);

                return ['id' => $b->id, 'year' => $b->year, 'name' => $b->name, 'revenue' => $sum(['revenue']), 'cost' => $sum(['cogs', 'expense']), 'url' => route('admin.accounting.budgets.show', $b)];
            })->values()->all(),
            'next_year' => max((int) Biz::today()->year, (int) Budget::query()->max('year') + 1),
            'can_manage' => (bool) $request->user()?->can('anggaran.kelola'),
            'urls' => ['store' => route('admin.accounting.budgets.store'), 'report' => route('admin.accounting.budget-report.index')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'year' => ['required', 'integer', 'min:2000', 'max:2100', Rule::unique('budgets', 'year')],
            'name' => ['required', 'string', 'max:120'],
            'copy_from' => ['nullable', 'integer', 'exists:budgets,id'],
        ]);

        $budget = DB::transaction(function () use ($data, $request) {
            $budget = Budget::create(['year' => $data['year'], 'name' => $data['name'], 'created_by' => $request->user()?->id]);
            if (! empty($data['copy_from'])) {
                foreach (BudgetLine::query()->where('budget_id', $data['copy_from'])->get() as $line) {
                    $budget->lines()->create(['account_id' => $line->account_id, 'month' => $line->month, 'amount' => $line->amount]);
                }
            }

            return $budget;
        });

        return redirect()->route('admin.accounting.budgets.show', $budget)->with('success', 'Anggaran dibuat. Isi angka per akun lalu simpan.');
    }

    public function show(Request $request, Budget $budget): Response
    {
        $lines = $budget->lines()->get()->groupBy('account_id');
        $accounts = Account::query()->whereIn('type', Budget::TYPES)->where('is_active', true)->orderBy('code')->get();
        $used = $lines->keys()->all();

        return Inertia::render('admin/accounting/budgets/show', [
            'budget' => ['id' => $budget->id, 'year' => $budget->year, 'name' => $budget->name, 'notes' => $budget->notes ?? ''],
            'rows' => $lines->map(function ($group, $accountId) {
                $account = Account::query()->findOrFail($accountId);
                $months = array_fill(0, 12, 0.0);
                foreach ($group as $line) {
                    $months[$line->month - 1] = $line->amount;
                }

                return ['account_id' => (string) $account->id, 'label' => $account->label(), 'type' => $account->type, 'months' => $months];
            })->sortBy('label')->values()->all(),
            'accounts' => $accounts->filter(fn (Account $a) => ! in_array($a->id, $used, true))->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label(), 'type' => $a->type])->values()->all(),
            'types' => ['revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'],
            'can_manage' => (bool) $request->user()?->can('anggaran.kelola'),
            'urls' => [
                'index' => route('admin.accounting.budgets.index'), 'update' => route('admin.accounting.budgets.update', $budget), 'destroy' => route('admin.accounting.budgets.destroy', $budget),
                'report' => route('admin.accounting.budget-report.index', ['year' => $budget->year]),
            ],
        ]);
    }

    public function update(Request $request, Budget $budget): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'rows' => ['present', 'array', 'max:300'],
            'rows.*.account_id' => ['required', 'integer', 'distinct', Rule::exists('accounts', 'id')->whereIn('type', Budget::TYPES)],
            'rows.*.months' => ['required', 'array', 'size:12'],
            'rows.*.months.*' => ['required', 'numeric', 'min:0', 'max:9999999999999'],
        ]);

        DB::transaction(function () use ($budget, $data) {
            $budget->update(['name' => $data['name'], 'notes' => $data['notes'] ?? null]);
            $budget->replaceLines($data['rows']);
        });

        return back()->with('success', 'Anggaran disimpan.');
    }

    public function destroy(Budget $budget): RedirectResponse
    {
        $budget->delete() || throw new DomainException('Anggaran tidak bisa dihapus.');

        return redirect()->route('admin.accounting.budgets.index')->with('success', 'Anggaran dihapus.');
    }
}
