<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Support\BudgetReport;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\Csv;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Realisasi anggaran per akun: anggaran vs buku besar pada rentang bulan. Izin `akuntansi.lihat` ditegakkan middleware rute. */
class BudgetReportController extends Controller
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    public function index(Request $request): Response
    {
        $budgets = Budget::query()->orderByDesc('year')->get();
        $budget = $this->budget($request, $budgets);

        return Inertia::render('admin/accounting/budgets/report', [
            'years' => $budgets->mapWithKeys(fn (Budget $b) => [(string) $b->year => $b->name])->all(),
            'year' => $budget ? (string) $budget->year : null,
            'from' => $this->month($request, 'from', 1),
            'to' => $this->month($request, 'to', $this->defaultTo($budget)),
            'months' => self::MONTHS,
            'report' => $budget ? BudgetReport::build($budget, $this->month($request, 'from', 1), $this->month($request, 'to', $this->defaultTo($budget))) : null,
            'urls' => ['index' => route('admin.accounting.budget-report.index'), 'csv' => route('admin.accounting.budget-report.csv'), 'budgets' => route('admin.accounting.budgets.index')],
        ]);
    }

    public function csv(Request $request): StreamedResponse
    {
        $budget = $this->budget($request, Budget::query()->orderByDesc('year')->get()) ?? abort(404);
        $from = $this->month($request, 'from', 1);
        $to = $this->month($request, 'to', $this->defaultTo($budget));
        $rows = [];
        foreach (BudgetReport::build($budget, $from, $to)['groups'] as $group) {
            foreach ($group['rows'] as $r) {
                $rows[] = [$group['label'], $r['code'], $r['name'], $r['budget'], $r['actual'], $r['variance'], $r['used_pct']];
            }
            $rows[] = ["Total {$group['label']}", '', '', $group['budget'], $group['actual'], $group['variance'], ''];
        }

        return Csv::download("realisasi-anggaran-{$budget->year}.csv", 'Realisasi Anggaran', "{$budget->name} · ".self::MONTHS[$from - 1].' sampai '.self::MONTHS[$to - 1]." {$budget->year}",
            ['Kelompok', 'Kode', 'Akun', 'Anggaran', 'Realisasi', 'Selisih (+ menguntungkan)', '% terpakai'], $rows);
    }

    /** @param  iterable<Budget>  $budgets */
    private function budget(Request $request, iterable $budgets): ?Budget
    {
        $budgets = collect($budgets);
        $year = (int) $request->query('year');

        return $budgets->firstWhere('year', $year) ?? $budgets->firstWhere('year', (int) Biz::today()->year) ?? $budgets->first();
    }

    private function defaultTo(?Budget $budget): int
    {
        return $budget && $budget->year === (int) Biz::today()->year ? (int) Biz::today()->month : 12;
    }

    private function month(Request $request, string $key, int $default): int
    {
        $value = (int) $request->query($key, $default);

        return $value >= 1 && $value <= 12 ? $value : $default;
    }
}
