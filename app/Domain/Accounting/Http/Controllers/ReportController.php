<?php

namespace App\Domain\Accounting\Http\Controllers;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\FxRevaluator;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Invoice;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\ReportDownload;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

/**
 * Laporan akuntansi (buku besar, neraca saldo, laba rugi, neraca, pemeriksaan buku). Rentang tanggal lewat query string
 * (`from`, `to`); `format=xlsx|pdf` mengunduh Excel atau PDF berkop. Semua angka dari Reports/Ledger.
 */
class ReportController extends Controller
{
    private function date(Request $request, string $key, CarbonImmutable $fallback): CarbonImmutable
    {
        try {
            return $request->query($key) ? CarbonImmutable::parse((string) $request->query($key))->startOfDay() : $fallback;
        } catch (Throwable) {
            return $fallback;
        }
    }

    /** @return array{CarbonImmutable, CarbonImmutable} */
    private function range(Request $request): array
    {
        return [$this->date($request, 'from', Biz::today()->toImmutable()->startOfMonth()), $this->date($request, 'to', Biz::today()->toImmutable())];
    }

    /**
     * @param  list<array{0: string, 1?: string, 2?: int, 3?: int, 4?: int}>  $columns
     * @param  list<array{type?: string, cells: list<mixed>}>  $rows
     * @param  array<string, string>  $meta
     */
    private function download(string $format, string $title, ?CarbonImmutable $from, CarbonImmutable $to, array $columns, array $rows, array $meta = [], bool $landscape = false, ?string $note = null): HttpResponse
    {
        $period = $from ? ['Periode' => $from->translatedFormat('d F Y').' – '.$to->translatedFormat('d F Y')] : ['Per tanggal' => $to->translatedFormat('d F Y')];

        return ReportDownload::send(['title' => $title, 'meta' => $period + $meta + ['Mata uang' => 'Rupiah (IDR)'], 'columns' => $columns, 'rows' => $rows, 'landscape' => $landscape, 'note' => $note ?? ''], $format, $title.'-'.$to->toDateString());
    }

    /**
     * Kelompok akun (judul, daftar akun, total) menjadi baris laporan.
     *
     * @param  list<array{code: string, name: string, amount: float}>  $accounts
     * @return list<array{type?: string, cells: list<mixed>}>
     */
    private function section(string $label, array $accounts, ?string $totalLabel = null): array
    {
        $rows = [['type' => 'group', 'cells' => [$label]]];
        foreach ($accounts as $a) {
            $rows[] = ['type' => 'sub', 'cells' => [$a['code'], $a['name'], $a['amount']]];
        }
        $rows[] = ['type' => 'total', 'cells' => ['', $totalLabel ?? 'Total '.mb_strtolower($label), round((float) array_sum(array_column($accounts, 'amount')), 2)]];

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function urls(string $route, array $query): array
    {
        return ['index' => route($route), 'export' => route($route, $query)];
    }

    /**
     * @param  list<array{account: Account, amount: float}>  $rows
     * @return list<array{code: string, name: string, amount: float}>
     */
    private function amounts(array $rows): array
    {
        return array_map(fn (array $r) => ['code' => $r['account']->code, 'name' => $r['account']->name, 'amount' => $r['amount']], $rows);
    }

    public function ledger(Request $request): Response|HttpResponse
    {
        [$from, $to] = $this->range($request);
        // Satu akun dengan puluhan ribu baris tidak boleh dimuat sekaligus ke halaman: rentang dibatasi 12 bulan (persilakan memilih rentang lain).
        $clamped = $from->lt($to->subYear());
        $clamped && $from = $to->subYear()->addDay();
        $account = $request->integer('account') ? Account::find($request->integer('account')) : null;
        $ledger = $account ? Reports::ledger($account, $from, $to) : null;

        if ($format = ReportDownload::wants($request)) {
            $rows = [];
            if ($ledger) {
                $rows[] = ['cells' => ['', '', 'Saldo awal', null, null, $ledger['opening']], 'type' => 'total'];
                foreach ($ledger['rows'] as $r) {
                    $rows[] = ['cells' => [$r['journal']->date->translatedFormat('d M Y'), $r['journal']->number, $r['journal']->description, $r['line']->debit, $r['line']->credit, $r['balance']]];
                }
                $rows[] = ['type' => 'grand', 'cells' => ['', '', 'Saldo akhir', null, null, $ledger['closing']]];
            }

            return $this->download($format, 'Buku Besar', $from, $to, [['Tanggal', 'left', 14, 11], ['No. jurnal', 'left', 20, 16], ['Keterangan', 'left', 50, 33], ['Debit', 'right', 18, 14], ['Kredit', 'right', 18, 14], ['Saldo', 'right', 20, 14]],
                $rows, ['Akun' => $account?->label() ?? '(belum memilih akun)'], true, $account ? null : 'Pilih akun terlebih dahulu pada layar Buku Besar.');
        }

        return Inertia::render('admin/accounting/general-ledger/index', [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'notice' => $clamped ? 'Buku besar dibatasi 12 bulan terakhir dari tanggal akhir. Pilih rentang yang lebih pendek untuk periode lain.' : null,
            'accounts' => Account::orderBy('code')->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            'account' => $account ? ['id' => (string) $account->id, 'label' => $account->label(), 'normal' => $account->isDebitNormal() ? 'debit' : 'kredit'] : null,
            'ledger' => $ledger ? [
                'opening' => $ledger['opening'], 'closing' => $ledger['closing'],
                'rows' => array_map(fn (array $r) => [
                    'id' => $r['line']->id, 'date' => $r['journal']->date->toDateString(), 'number' => $r['journal']->number, 'url' => route('admin.accounting.journals.show', $r['journal']),
                    'description' => $r['journal']->description, 'memo' => $r['line']->memo, 'debit' => $r['line']->debit, 'credit' => $r['line']->credit, 'balance' => $r['balance'],
                ], $ledger['rows']),
            ] : null,
            'urls' => $this->urls('admin.accounting.general-ledger.index', array_filter(['from' => $from->toDateString(), 'to' => $to->toDateString(), 'account' => $account?->id])),
        ]);
    }

    public function trialBalance(Request $request): Response|HttpResponse
    {
        [$from, $to] = $this->range($request);
        $rows = Reports::trialBalance($from, $to);

        if ($format = ReportDownload::wants($request)) {
            $lines = array_map(fn ($r) => ['cells' => [$r['account']->code, $r['account']->name, $r['opening'], $r['debit'], $r['credit'], max($r['closing'], 0), max(-$r['closing'], 0)]], $rows);
            $lines[] = ['type' => 'grand', 'cells' => ['', 'TOTAL', null, array_sum(array_column($rows, 'debit')), array_sum(array_column($rows, 'credit')),
                array_sum(array_map(fn ($r) => max($r['closing'], 0), $rows)), array_sum(array_map(fn ($r) => max(-$r['closing'], 0), $rows))]];

            return $this->download($format, 'Neraca Saldo', $from, $to, [['Kode', 'left', 10, 8], ['Akun', 'left', 40, 28], ['Saldo awal (D+/K-)', 'right', 20, 13], ['Mutasi debit', 'right', 18, 13], ['Mutasi kredit', 'right', 18, 13], ['Saldo akhir debit', 'right', 18, 13], ['Saldo akhir kredit', 'right', 18, 13]],
                $lines, [], true);
        }

        $debit = array_sum(array_map(fn ($r) => max($r['closing'], 0), $rows));
        $credit = array_sum(array_map(fn ($r) => max(-$r['closing'], 0), $rows));

        return Inertia::render('admin/accounting/trial-balance/index', [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'rows' => array_map(fn ($r) => [
                'id' => $r['account']->id, 'code' => $r['account']->code, 'name' => $r['account']->name, 'opening' => $r['opening'], 'debit' => $r['debit'], 'credit' => $r['credit'],
                'closing_debit' => max($r['closing'], 0), 'closing_credit' => max(-$r['closing'], 0),
            ], $rows),
            'totals' => ['debit' => array_sum(array_column($rows, 'debit')), 'credit' => array_sum(array_column($rows, 'credit')), 'closing_debit' => $debit, 'closing_credit' => $credit],
            'balanced' => abs($debit - $credit) <= 0.005,
            'urls' => $this->urls('admin.accounting.trial-balance.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ]);
    }

    public function incomeStatement(Request $request): Response|HttpResponse
    {
        [$from, $to] = $this->range($request);
        $report = Reports::incomeStatement($from, $to);

        if ($format = ReportDownload::wants($request)) {
            $lines = [...$this->section('Pendapatan', $this->amounts($report['revenue'])), ...$this->section('Harga pokok penjualan', $this->amounts($report['cogs']), 'Total harga pokok'),
                ['type' => 'grand', 'cells' => ['', 'Laba kotor', $report['gross']]], ...$this->section('Beban operasional', $this->amounts($report['expense'])),
                ['type' => 'grand', 'cells' => ['', 'Laba bersih', $report['net']]]];

            return $this->download($format, 'Laporan Laba Rugi', $from, $to, [['Kode', 'left', 10, 12], ['Akun', 'left', 50, 58], ['Jumlah (Rp)', 'right', 20, 30]], $lines);
        }

        $groups = [];
        foreach (['revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'] as $key => $label) {
            $groups[] = ['key' => $key, 'label' => $label, 'rows' => $this->amounts($report[$key]), 'total' => round((float) collect($report[$key])->sum('amount'), 2)];
        }

        return Inertia::render('admin/accounting/income-statement/index', [
            'range' => ['from' => $from->toDateString(), 'to' => $to->toDateString()],
            'groups' => $groups, 'gross' => $report['gross'], 'net' => $report['net'],
            'empty' => ! $report['revenue'] && ! $report['cogs'] && ! $report['expense'],
            'urls' => $this->urls('admin.accounting.income-statement.index', ['from' => $from->toDateString(), 'to' => $to->toDateString()]),
        ]);
    }

    public function balanceSheet(Request $request): Response|HttpResponse
    {
        $to = $this->date($request, 'to', Biz::today()->toImmutable());
        $report = Reports::balanceSheet($to);

        if ($format = ReportDownload::wants($request)) {
            $equity = [...$this->amounts($report['equity']), ['code' => '', 'name' => 'Laba berjalan (belum ditutup)', 'amount' => $report['earnings']]];
            $lines = [...$this->section('Aset', $this->amounts($report['asset'])), ['type' => 'grand', 'cells' => ['', 'TOTAL ASET', $report['assets']]],
                ...$this->section('Kewajiban', $this->amounts($report['liability'])), ...$this->section('Ekuitas', $equity),
                ['type' => 'grand', 'cells' => ['', 'TOTAL KEWAJIBAN DAN EKUITAS', round($report['liabilities'] + $report['equities'], 2)]]];

            return $this->download($format, 'Laporan Posisi Keuangan (Neraca)', null, $to, [['Kode', 'left', 10, 12], ['Akun', 'left', 50, 58], ['Jumlah (Rp)', 'right', 20, 30]], $lines);
        }

        return Inertia::render('admin/accounting/balance-sheet/index', [
            'range' => ['to' => $to->toDateString()],
            'assets' => $this->amounts($report['asset']), 'liabilities' => $this->amounts($report['liability']), 'equity' => $this->amounts($report['equity']),
            'earnings' => $report['earnings'],
            'totals' => ['assets' => $report['assets'], 'liabilities' => $report['liabilities'], 'equities' => $report['equities'], 'liabilities_equities' => round($report['liabilities'] + $report['equities'], 2)],
            'difference' => round($report['assets'] - $report['liabilities'] - $report['equities'], 2),
            'urls' => $this->urls('admin.accounting.balance-sheet.index', ['to' => $to->toDateString()]),
        ]);
    }

    /** @return list<array{label: string, ledger: float, subledger: float, note: string}> */
    private function checks(): array
    {
        $stock = (float) DB::table('stock_movements')->join('items', 'items.id', '=', 'stock_movements.item_id')->sum(DB::raw('stock_movements.qty * items.avg_cost'));

        return [
            ['label' => 'Piutang usaha', 'ledger' => Reports::balance(AccountingSettings::account('receivable'), Biz::today()),
                'subledger' => round((float) Invoice::where('status', 'issued')->get()->sum(fn (Invoice $i) => $i->outstandingBase()) + FxRevaluator::active()['receivable'], 2), 'note' => 'Buku besar vs sisa tagihan semua faktur'],
            ['label' => 'Utang usaha', 'ledger' => Reports::balance(AccountingSettings::account('payable'), Biz::today()),
                'subledger' => round((float) SupplierBill::whereIn('status', ['open', 'hold'])->get()->sum(fn (SupplierBill $b) => $b->outstandingBase()) + FxRevaluator::active()['payable'], 2), 'note' => 'Buku besar vs sisa semua tagihan pemasok'],
            ['label' => 'Persediaan', 'ledger' => Reports::balance(AccountingSettings::account('inventory')),
                'subledger' => round($stock, 2), 'note' => 'Buku besar vs jumlah stok x harga pokok rata-rata saat ini (selisih kecil wajar bila harga pokok bergeser)'],
        ];
    }

    /** Memeriksa buku besar terhadap buku pembantu (faktur, tagihan, stok). Selisih berarti ada yang belum dijurnalkan atau saldo awal belum dimasukkan. */
    public function reconciliation(Request $request): Response|HttpResponse
    {
        $checks = $this->checks();

        if ($format = ReportDownload::wants($request)) {
            $lines = array_map(fn ($c) => ['cells' => [$c['label'], $c['ledger'], $c['subledger'], round($c['ledger'] - $c['subledger'], 2), $c['note']]], $checks);

            return $this->download($format, 'Pemeriksaan Buku', null, Biz::today()->toImmutable(), [['Pemeriksaan', 'left', 26, 18], ['Buku besar', 'right', 20, 16], ['Buku pembantu', 'right', 20, 16], ['Selisih', 'right', 18, 14], ['Keterangan', 'left', 60, 36]], $lines, [], true);
        }

        return Inertia::render('admin/accounting/reconciliation/index', [
            'checks' => array_map(fn ($c) => $c + ['difference' => round($c['ledger'] - $c['subledger'], 2)], $checks),
            'pending' => array_map('count', Ledger::pending()),
            'start' => AccountingSettings::startDate()?->toDateString(),
            'locked' => AccountingSettings::lockedUntil()?->toDateString(),
            'urls' => ['export' => route('admin.accounting.reconciliation.index'), 'backfill' => route('admin.accounting.reconciliation.backfill')],
        ]);
    }

    /** Menjurnalkan dokumen aktif yang belum berjurnal; aman diulang. DomainException (mis. akun tidak ada) jadi notifikasi galat. */
    public function backfill(): RedirectResponse
    {
        $done = Ledger::backfill();

        return back()->with('success', $done
            ? array_sum($done).' dokumen dijurnalkan ('.collect($done)->map(fn ($n, $l) => "$l: $n")->implode(', ').')'
            : 'Tidak ada yang perlu dijurnalkan.');
    }
}
