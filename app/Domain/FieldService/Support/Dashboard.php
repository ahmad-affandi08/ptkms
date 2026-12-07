<?php

namespace App\Domain\FieldService\Support;

use App\Domain\FieldService\Models\ServiceReport;
use App\Models\User;
use App\Support\Biz;

/** Isi dasbor Servis lapangan: antrean laporan, grafik bulanan, dan laporan terbaru; teknisi hanya melihat laporannya sendiri. */
final class Dashboard
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** @return array{kpis?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, charts?: list<array<string, mixed>>, tables?: list<array<string, mixed>>} */
    public static function for(User $user): array
    {
        if (! $user->canAny(['servis.kelola', 'servis.kerjakan'])) {
            return [];
        }

        $index = route('admin.field-service.service-reports.index');
        $byStatus = fn (string $status) => $index.'?'.http_build_query(['filters' => ['status' => $status]]);
        $open = ServiceReport::visibleTo($user)->whereIn('status', ['open', 'progress'])->selectRaw('status, COUNT(*) as n')->groupBy('status')->pluck('n', 'status');
        [$new, $progress] = [(int) ($open['open'] ?? 0), (int) ($open['progress'] ?? 0)];

        $tasks = array_values(array_filter([
            ['label' => 'Laporan servis belum dikerjakan', 'count' => $new, 'url' => $byStatus('open'), 'tone' => 'bad', 'detail' => 'Status Baru, belum ditugaskan'],
            ['label' => 'Laporan servis sedang dikerjakan', 'count' => $progress, 'url' => $byStatus('progress'), 'tone' => 'info', 'detail' => 'Sedang ditangani teknisi'],
        ], fn (array $t) => $t['count'] > 0));

        return [
            'kpis' => [[
                'label' => 'Laporan servis berjalan', 'value' => (string) ($new + $progress), 'hint' => "$new belum dikerjakan, $progress sedang dikerjakan",
                'url' => $index, 'tone' => $new ? 'warn' : 'good', 'priority' => 22,
            ]],
            'tasks' => $tasks,
            'charts' => [self::monthlyChart($user)],
            'tables' => [self::latestTable($user, $index)],
        ];
    }

    /** @return array<string, mixed> */
    private static function monthlyChart(User $user): array
    {
        $from = Biz::today()->startOfMonth()->subMonths(5);
        $done = ServiceReport::visibleTo($user)->where('status', 'done')->where('completed_at', '>=', $from)
            ->selectRaw("DATE_FORMAT(completed_at, '%Y-%m') as ym, COUNT(*) as n")->groupBy('ym')->pluck('n', 'ym');

        $data = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $from->copy()->addMonths($i);
            $data[] = ['bulan' => self::MONTHS[$month->month - 1], 'selesai' => (int) ($done[$month->format('Y-m')] ?? 0)];
        }

        return [
            'key' => 'laporan-bulanan', 'title' => 'Laporan servis selesai per bulan', 'type' => 'bar', 'x' => 'bulan',
            'series' => [['name' => 'selesai', 'label' => 'Selesai', 'color' => 'green']], 'data' => $data,
        ];
    }

    /** @return array<string, mixed> */
    private static function latestTable(User $user, string $index): array
    {
        return [
            'title' => 'Laporan servis terbaru', 'url' => $index,
            'columns' => [['key' => 'nomor', 'label' => 'Nomor'], ['key' => 'klien', 'label' => 'Klien'], ['key' => 'status', 'label' => 'Status'], ['key' => 'tanggal', 'label' => 'Tanggal']],
            'rows' => ServiceReport::visibleTo($user)->latest('opened_at')->latest('id')->limit(5)->get()->map(fn (ServiceReport $r) => [
                'nomor' => $r->dispatch_no, 'klien' => $r->customer_name, 'status' => ServiceReport::STATUSES[$r->status] ?? $r->status,
                'tanggal' => $r->opened_at->format('d/m/Y'), 'url' => route('admin.field-service.service-reports.show', $r->id),
            ])->all(),
        ];
    }
}
