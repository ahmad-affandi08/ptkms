<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Budget;
use Illuminate\Support\Facades\DB;

/** Realisasi anggaran: anggaran bulan-bulan terpilih dibandingkan dengan mutasi akun di buku besar pada rentang yang sama. */
final class BudgetReport
{
    /**
     * @return array{
     *     groups: list<array{type: string, label: string, rows: list<array{account_id: int, code: string, name: string, budget: float, actual: float, variance: float, used_pct: float|null}>, budget: float, actual: float, variance: float}>,
     *     net: array{budget: float, actual: float, variance: float}
     * }
     */
    public static function build(Budget $budget, int $fromMonth, int $toMonth): array
    {
        $fromMonth = max(1, min(12, $fromMonth));
        $toMonth = max($fromMonth, min(12, $toMonth));
        $from = sprintf('%d-%02d-01', $budget->year, $fromMonth);
        $to = date('Y-m-t', (int) strtotime(sprintf('%d-%02d-01', $budget->year, $toMonth)));

        /** @var array<int, float> $planned */
        $planned = $budget->lines()->whereBetween('month', [$fromMonth, $toMonth])->selectRaw('account_id, SUM(amount) as amount')->groupBy('account_id')->pluck('amount', 'account_id')->map(fn ($v) => (float) $v)->all();
        $moves = DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')->whereBetween('journals.date', [$from, $to])
            ->whereIn('journal_lines.account_id', Account::query()->whereIn('type', Budget::TYPES)->pluck('id'))
            ->selectRaw('journal_lines.account_id as account_id, COALESCE(SUM(journal_lines.debit), 0) as d, COALESCE(SUM(journal_lines.credit), 0) as c')->groupBy('journal_lines.account_id')->get()->keyBy('account_id');

        $labels = ['revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'];
        $groups = [];
        $net = ['budget' => 0.0, 'actual' => 0.0, 'variance' => 0.0];
        foreach (Budget::TYPES as $type) {
            $rows = [];
            foreach (Account::query()->where('type', $type)->orderBy('code')->get() as $account) {
                $budgeted = round($planned[$account->id] ?? 0.0, 2);
                $move = $moves[$account->id] ?? null;
                $actual = $move ? round($account->isDebitNormal() ? (float) $move->d - (float) $move->c : (float) $move->c - (float) $move->d, 2) : 0.0;
                if ($budgeted == 0.0 && $actual == 0.0) {
                    continue;
                }
                // Selisih positif = menguntungkan: pendapatan di atas anggaran, atau biaya di bawah anggaran.
                $variance = round($type === 'revenue' ? $actual - $budgeted : $budgeted - $actual, 2);
                $rows[] = ['account_id' => $account->id, 'code' => $account->code, 'name' => $account->name, 'budget' => $budgeted, 'actual' => $actual, 'variance' => $variance, 'used_pct' => $budgeted > 0 ? round($actual / $budgeted * 100, 1) : null];
            }
            $budgetTotal = round(array_sum(array_column($rows, 'budget')), 2);
            $actualTotal = round(array_sum(array_column($rows, 'actual')), 2);
            $groups[] = ['type' => $type, 'label' => $labels[$type], 'rows' => $rows, 'budget' => $budgetTotal, 'actual' => $actualTotal, 'variance' => round(array_sum(array_column($rows, 'variance')), 2)];
            $sign = $type === 'revenue' ? 1 : -1;
            $net['budget'] += $sign * $budgetTotal;
            $net['actual'] += $sign * $actualTotal;
        }
        $net = ['budget' => round($net['budget'], 2), 'actual' => round($net['actual'], 2), 'variance' => round($net['actual'] - $net['budget'], 2)];

        return ['groups' => $groups, 'net' => $net];
    }
}
