<?php

namespace App\Domain\FieldService\Http\Controllers;

use App\Domain\FieldService\Models\ServiceReport;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\ReportDownload;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Inertia\Inertia;
use Inertia\Response;

/** Rekap laporan servis per teknisi dalam satu bulan (menurut tanggal dispatch), dengan unduhan Excel dan PDF. Izin: `servis.kelola`. */
class ServiceRecapController extends Controller
{
    public function __invoke(Request $request): Response|HttpResponse
    {
        $value = (string) $request->query('month', '');
        $month = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $value) === 1 ? $value : Biz::today()->format('Y-m');
        $start = CarbonImmutable::parse("$month-01")->startOfMonth();
        $data = $this->rows($start);

        if ($format = ReportDownload::wants($request)) {
            $lines = array_map(fn (array $r) => ['cells' => [$r['name'], $r['open'], $r['progress'], $r['done'], $r['total'], $r['avg_days']]], $data['rows']);
            $lines[] = ['type' => 'grand', 'cells' => ['TOTAL', ...array_values($data['totals'])]];

            return ReportDownload::send([
                'title' => 'Rekap Laporan Servis per Teknisi', 'meta' => ['Periode' => $start->translatedFormat('F Y'), 'Dasar' => 'Tanggal dispatch laporan'],
                'columns' => [['Teknisi', 'left', 30, 34], ['Baru', 'right', 10, 10], ['Dikerjakan', 'right', 13, 14], ['Selesai', 'right', 10, 12], ['Total', 'right', 10, 10], ['Rata-rata selesai (hari)', 'right', 22, 20, 1]],
                'rows' => $lines, 'note' => 'Rata-rata selesai: selisih tanggal dispatch ke tanggal selesai, hanya untuk laporan yang selesai.',
            ], $format, 'rekap-servis-'.$month);
        }

        return Inertia::render('admin/field-service/service-reports/recap', [
            'month' => $month,
            'months' => collect(range(0, 11))->mapWithKeys(fn ($i) => [Biz::today()->startOfMonth()->subMonths($i)->format('Y-m') => Biz::today()->startOfMonth()->subMonths($i)->translatedFormat('F Y')])->all(),
            ...$data,
            'urls' => ['index' => route('admin.field-service.service-reports.recap'), 'export' => route('admin.field-service.service-reports.recap', ['month' => $month]), 'reports' => route('admin.field-service.service-reports.index')],
        ]);
    }

    /** @return array{rows: array<int, array<string, mixed>>, totals: array<string, mixed>} */
    private function rows(CarbonImmutable $start): array
    {
        $reports = ServiceReport::query()->with('technician:id,name')->whereBetween('opened_at', [$start, $start->endOfMonth()])->get();
        $row = fn ($set) => [
            'open' => $set->where('status', 'open')->count(), 'progress' => $set->where('status', 'progress')->count(), 'done' => $set->where('status', 'done')->count(), 'total' => $set->count(),
            'avg_days' => ($done = $set->where('status', 'done')->filter(fn (ServiceReport $r) => $r->completed_at !== null))->isEmpty() ? null
                : round((float) $done->avg(fn (ServiceReport $r) => $r->opened_at->diffInHours($r->completed_at, true) / 24), 1),
        ];

        $rows = $reports->groupBy(fn (ServiceReport $r) => $r->technician->name ?? 'Belum ditugaskan')->map(fn ($set, $name) => ['name' => $name, ...$row($set)])
            ->sortBy(fn (array $r) => $r['name'] === 'Belum ditugaskan' ? 1 : 0)->values()->all();

        return ['rows' => $rows, 'totals' => $row($reports)];
    }
}
