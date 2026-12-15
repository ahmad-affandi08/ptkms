<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Support\BudgetReport;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\ReportDownload;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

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
            'urls' => ['index' => route('admin.accounting.budget-report.index'), 'export' => route('admin.accounting.budget-report.export'), 'budgets' => route('admin.accounting.budgets.index')],
        ]);
    }

    public function export(Request $request): HttpResponse
    {
        $budget = $this->budget($request, Budget::query()->orderByDesc('year')->get()) ?? abort(404);
        $from = $this->month($request, 'from', 1);
        $to = $this->month($request, 'to', $this->defaultTo($budget));
        $lines = [];
        foreach (BudgetReport::build($budget, $from, $to)['groups'] as $group) {
            $lines[] = ['type' => 'group', 'cells' => [$group['label']]];
            foreach ($group['rows'] as $r) {
                $lines[] = ['type' => 'sub', 'cells' => [$r['code'], $r['name'], $r['budget'], $r['actual'], $r['variance'], $r['used_pct']]];
            }
            $lines[] = ['type' => 'total', 'cells' => ['', "Total {$group['label']}", $group['budget'], $group['actual'], $group['variance'], null]];
        }

        return ReportDownload::send([
            'title' => 'Realisasi Anggaran', 'meta' => ['Anggaran' => $budget->name, 'Periode' => self::MONTHS[$from - 1].' sampai '.self::MONTHS[$to - 1]." {$budget->year}", 'Mata uang' => 'Rupiah (IDR)'], 'landscape' => true,
            'columns' => [['Kode', 'left', 10, 8], ['Akun', 'left', 42, 32], ['Anggaran', 'right', 18, 15], ['Realisasi', 'right', 18, 15], ['Selisih (+ menguntungkan)', 'right', 22, 16], ['% terpakai', 'right', 12, 10, 1]],
            'rows' => $lines, 'note' => 'Selisih positif berarti menguntungkan: pendapatan di atas anggaran atau biaya di bawah anggaran.',
        ], ReportDownload::wants($request) ?? 'xlsx', "realisasi-anggaran-{$budget->year}");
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
