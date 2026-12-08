<?php

namespace App\Domain\Sales\Support;

use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\SalesServiceProvider as Sales;
use App\Models\User;
use App\Support\Aging;
use App\Support\Biz;
use App\Support\Money;

/** Isi dasbor domain Penjualan (kontrak: docs/ARCHITECTURE.md bagian 4.9); satu query agregat per widget. */
final class Dashboard
{
    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** @return array{kpis: list<array<string, mixed>>, tasks: list<array<string, mixed>>, charts: list<array<string, mixed>>, tables: list<array<string, mixed>>}|array{} */
    public static function for(User $user): array
    {
        if (! $user->canAny([...Sales::QUOTATION_ACCESS, 'pengiriman.kelola', 'faktur.kelola'])) {
            return [];
        }

        $crm = $user->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim']);
        $quotes = $user->canAny(Sales::QUOTATION_ACCESS);
        $invoices = $user->canAny(Sales::INVOICE_ACCESS);
        $receivables = $user->canAny(Sales::RECEIVABLES_ACCESS);
        $out = ['kpis' => [], 'tasks' => [], 'charts' => [], 'tables' => []];

        if ($crm) {
            $open = Opportunity::visibleTo($user)->whereNotIn('stage', ['won', 'lost'])->selectRaw('COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->first();
            $out['kpis'][] = ['label' => 'Pipeline berjalan', 'value' => Money::rp($open?->getAttribute('total')), 'hint' => (int) $open?->getAttribute('n').' prospek', 'url' => route('admin.sales.opportunities.index'), 'priority' => 10];
            $out['charts'][] = self::funnel($user);
            self::task($out, 'Tindak lanjut jatuh tempo', CrmActivity::visibleTo($user)->due()->count(), route('admin.sales.crm-activities.index', ['filters' => ['due' => '1']]), 'warn');
        }

        $quotes && self::task($out, 'Penawaran menunggu persetujuan Anda', Sales::approvalsFor($user), route('admin.sales.quotations.index', ['filters' => ['status' => 'pending_approval']]), 'warn');
        $user->can('pengiriman.kelola') && self::task($out, 'Pesanan siap dikirim', SalesOrder::whereIn('status', ['confirmed', 'partial'])->count(), route('admin.sales.sales-orders.index'), 'info');

        if ($receivables) {
            $ar = Invoice::visibleTo($user)->open()->selectRaw('COUNT(*) as n, COALESCE(SUM((total - paid_total) * exchange_rate), 0) as due, COALESCE(SUM(due_date < ?), 0) as late, COALESCE(SUM(CASE WHEN due_date < ? THEN (total - paid_total) * exchange_rate END), 0) as late_due', [Biz::today()->toDateString(), Biz::today()->toDateString()])->first();
            $late = (int) $ar?->getAttribute('late');
            $out['kpis'][] = [
                'label' => 'Piutang belum lunas', 'value' => Money::rp($ar?->getAttribute('due')), 'hint' => (int) $ar?->getAttribute('n')." faktur, $late lewat jatuh tempo",
                'url' => route('admin.sales.receivables-aging.index'), 'priority' => 3, ...($late > 0 ? ['tone' => 'bad'] : []),
            ];
            self::task($out, 'Faktur lewat jatuh tempo', $late, route('admin.sales.invoices.index', ['filters' => ['view' => 'overdue']]), 'bad', Money::rp($ar?->getAttribute('late_due')).' belum dibayar');
        }

        $invoices && $out['charts'][] = self::monthly($user);
        $receivables && $out['charts'][] = self::aging($user);
        $receivables && $out['tables'][] = self::overdueTable($user);
        $quotes && $out['tables'][] = self::quotationTable($user);

        return $out;
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $out
     */
    private static function task(array &$out, string $label, int $count, string $url, string $tone, ?string $detail = null): void
    {
        $count > 0 && $out['tasks'][] = ['label' => $label, 'count' => $count, 'url' => $url, 'tone' => $tone, ...($detail ? ['detail' => $detail] : [])];
    }

    /** @return array<string, mixed> */
    private static function funnel(User $user): array
    {
        $sums = Opportunity::visibleTo($user)->where('stage', '!=', 'lost')->groupBy('stage')->selectRaw('stage, SUM(amount) as total')->pluck('total', 'stage');
        $data = [];
        foreach (array_diff_key(Opportunity::STAGES, ['lost' => 1]) as $stage => $label) {
            $data[] = ['tahap' => $label, 'nilai' => (float) ($sums[$stage] ?? 0)];
        }

        return [
            'key' => 'pipeline-tahap', 'title' => 'Pipeline per tahap', 'type' => 'funnel', 'x' => 'tahap', 'series' => [['name' => 'nilai', 'label' => 'Nilai prospek', 'color' => 'signal']],
            'data' => $data, 'money' => true, 'url' => route('admin.sales.opportunities.index'),
        ];
    }

    /** @return array<string, mixed> */
    private static function monthly(User $user): array
    {
        $from = Biz::today()->startOfMonth()->subMonths(5);
        $billed = Invoice::visibleTo($user)->where('status', 'issued')->whereDate('invoice_date', '>=', $from)
            ->groupBy('ym')->selectRaw("DATE_FORMAT(invoice_date, '%Y-%m') as ym, SUM(total * exchange_rate) as total")->pluck('total', 'ym');
        $paid = InvoicePayment::whereDate('paid_on', '>=', $from)->whereHas('invoice', fn ($q) => $q->visibleTo($user))
            ->groupBy('ym')->selectRaw("DATE_FORMAT(paid_on, '%Y-%m') as ym, SUM(amount * exchange_rate) as total")->pluck('total', 'ym');

        $data = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $from->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $data[] = ['bulan' => self::MONTHS[$month->month - 1], 'faktur' => (float) ($billed[$key] ?? 0), 'dibayar' => (float) ($paid[$key] ?? 0)];
        }

        return [
            'key' => 'faktur-bulanan', 'title' => 'Faktur terbit dan pembayaran masuk', 'type' => 'bar', 'x' => 'bulan',
            'series' => [['name' => 'faktur', 'label' => 'Faktur terbit', 'color' => 'signal'], ['name' => 'dibayar', 'label' => 'Dibayar', 'color' => 'green']],
            'data' => $data, 'money' => true, 'url' => route('admin.sales.invoices.index'), 'note' => '6 bulan terakhir; tanpa faktur batal.',
        ];
    }

    /** @return array<string, mixed> */
    private static function aging(User $user): array
    {
        $day = Biz::today()->toDateString();
        $sums = Invoice::visibleTo($user)->open()->groupBy('bucket')->selectRaw(
            "CASE WHEN DATEDIFF(?, due_date) <= 0 THEN 'current' WHEN DATEDIFF(?, due_date) <= 30 THEN 'd30' WHEN DATEDIFF(?, due_date) <= 60 THEN 'd60' WHEN DATEDIFF(?, due_date) <= 90 THEN 'd90' ELSE 'over' END as bucket, SUM((total - paid_total) * exchange_rate) as total",
            [$day, $day, $day, $day],
        )->pluck('total', 'bucket');

        return [
            'key' => 'umur-piutang', 'title' => 'Umur piutang', 'type' => 'stacked', 'x' => 'kelompok', 'series' => [['name' => 'piutang', 'label' => 'Piutang', 'color' => 'orange']],
            'data' => collect(Aging::BUCKETS)->map(fn (string $label, string $key) => ['kelompok' => $label, 'piutang' => (float) ($sums[$key] ?? 0)])->values()->all(),
            'money' => true, 'url' => route('admin.sales.receivables-aging.index'),
        ];
    }

    /** @return array<string, mixed> */
    private static function overdueTable(User $user): array
    {
        $rows = Invoice::visibleTo($user)->open()->whereDate('due_date', '<', Biz::today())->with('customer:id,name')->orderByRaw('(total - paid_total) * exchange_rate desc')->limit(5)->get()
            ->map(fn (Invoice $i) => ['number' => $i->number, 'customer' => $i->customer->name, 'due_date' => $i->due_date->format('d/m/Y'), 'outstanding' => $i->outstandingBase(), 'url' => route('admin.sales.invoices.show', $i)]);

        return [
            'title' => 'Faktur lewat jatuh tempo terbesar', 'url' => route('admin.sales.invoices.index', ['filters' => ['view' => 'overdue']]),
            'columns' => [['key' => 'number', 'label' => 'Nomor'], ['key' => 'customer', 'label' => 'Pelanggan'], ['key' => 'due_date', 'label' => 'Jatuh tempo'], ['key' => 'outstanding', 'label' => 'Sisa tagihan', 'align' => 'right', 'money' => true]],
            'rows' => $rows->all(),
        ];
    }

    /** @return array<string, mixed> */
    private static function quotationTable(User $user): array
    {
        $rows = Quotation::visibleTo($user)->with('customer:id,name')->latest('id')->limit(5)->get()
            ->map(fn (Quotation $q) => ['number' => $q->number, 'customer' => $q->customer->name, 'status' => Quotation::STATUSES[$q->status] ?? $q->status, 'total' => $q->total, 'url' => route('admin.sales.quotations.show', $q)]);

        return [
            'title' => 'Penawaran terbaru', 'url' => route('admin.sales.quotations.index'),
            'columns' => [['key' => 'number', 'label' => 'Nomor'], ['key' => 'customer', 'label' => 'Pelanggan'], ['key' => 'status', 'label' => 'Status'], ['key' => 'total', 'label' => 'Total', 'align' => 'right', 'money' => true]],
            'rows' => $rows->all(),
        ];
    }
}
