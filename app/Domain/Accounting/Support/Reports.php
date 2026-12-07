<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Laporan dari jurnal: semua angka berasal dari journal_lines, tidak dari dokumen. */
final class Reports
{
    /**
     * Jumlah debit dan kredit per akun pada rentang tanggal (batas null = tanpa batas).
     *
     * @return Collection<int, array{debit: float, credit: float}> dikunci id akun
     */
    private static function sums(?CarbonInterface $from, ?CarbonInterface $to): Collection
    {
        return DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            // Perbandingan langsung pada kolom DATE (bukan whereDate/date()): indeks journals.date bisa dipakai.
            ->when($from, fn ($q) => $q->where('journals.date', '>=', $from->toDateString()))->when($to, fn ($q) => $q->where('journals.date', '<=', $to->toDateString()))
            ->groupBy('journal_lines.account_id')->selectRaw('journal_lines.account_id, SUM(debit) as d, SUM(credit) as c')->get()
            ->mapWithKeys(fn ($r) => [(int) $r->account_id => ['debit' => (float) $r->d, 'credit' => (float) $r->c]]);
    }

    /**
     * Neraca saldo periode: saldo awal, mutasi, dan saldo akhir per akun (positif = debit, negatif = kredit).
     *
     * @return list<array{account: Account, opening: float, debit: float, credit: float, closing: float}>
     */
    public static function trialBalance(CarbonInterface $from, CarbonInterface $to): array
    {
        $before = self::sums(null, $from->copy()->subDay());
        $during = self::sums($from, $to);
        $rows = [];
        foreach (Account::orderBy('code')->get() as $account) {
            $opening = ($before[$account->id]['debit'] ?? 0) - ($before[$account->id]['credit'] ?? 0);
            $debit = $during[$account->id]['debit'] ?? 0;
            $credit = $during[$account->id]['credit'] ?? 0;
            if (abs($opening) + $debit + $credit > 0.004) {
                $rows[] = ['account' => $account, 'opening' => round($opening, 2), 'debit' => round($debit, 2), 'credit' => round($credit, 2), 'closing' => round($opening + $debit - $credit, 2)];
            }
        }

        return $rows;
    }

    /**
     * Laba rugi: pendapatan, harga pokok, dan beban pada rentang tanggal; angka positif di sisi normal akunnya.
     *
     * @return array{revenue: list<array{account: Account, amount: float}>, cogs: list<array{account: Account, amount: float}>, expense: list<array{account: Account, amount: float}>, gross: float, net: float}
     */
    public static function incomeStatement(?CarbonInterface $from, CarbonInterface $to): array
    {
        return self::statement(self::sums($from, $to));
    }

    /**
     * @param  Collection<int, array{debit: float, credit: float}>  $sums
     * @return array{revenue: list<array{account: Account, amount: float}>, cogs: list<array{account: Account, amount: float}>, expense: list<array{account: Account, amount: float}>, gross: float, net: float}
     */
    private static function statement(Collection $sums): array
    {
        $out = ['revenue' => [], 'cogs' => [], 'expense' => []];
        $total = ['revenue' => 0.0, 'cogs' => 0.0, 'expense' => 0.0];
        foreach (Account::whereIn('type', array_keys($out))->orderBy('code')->get() as $account) {
            $amount = round($account->isDebitNormal() ? ($sums[$account->id]['debit'] ?? 0) - ($sums[$account->id]['credit'] ?? 0) : ($sums[$account->id]['credit'] ?? 0) - ($sums[$account->id]['debit'] ?? 0), 2);
            if (abs($amount) > 0.004) {
                $out[$account->type][] = ['account' => $account, 'amount' => $amount];
                $total[$account->type] += $amount;
            }
        }

        return ['revenue' => $out['revenue'], 'cogs' => $out['cogs'], 'expense' => $out['expense'], 'gross' => round($total['revenue'] - $total['cogs'], 2), 'net' => round($total['revenue'] - $total['cogs'] - $total['expense'], 2)];
    }

    /**
     * Neraca per tanggal. Buku tidak ditutup per tahun, jadi seluruh laba rugi sampai tanggal itu ditampilkan sebagai satu baris ekuitas.
     *
     * @return array{asset: list<array{account: Account, amount: float}>, liability: list<array{account: Account, amount: float}>, equity: list<array{account: Account, amount: float}>, earnings: float, assets: float, liabilities: float, equities: float}
     */
    public static function balanceSheet(CarbonInterface $asOf): array
    {
        $sums = self::sums(null, $asOf);
        $out = ['asset' => [], 'liability' => [], 'equity' => []];
        $total = ['asset' => 0.0, 'liability' => 0.0, 'equity' => 0.0];
        foreach (Account::whereIn('type', array_keys($out))->orderBy('code')->get() as $account) {
            $amount = round($account->isDebitNormal() ? ($sums[$account->id]['debit'] ?? 0) - ($sums[$account->id]['credit'] ?? 0) : ($sums[$account->id]['credit'] ?? 0) - ($sums[$account->id]['debit'] ?? 0), 2);
            if (abs($amount) > 0.004) {
                $out[$account->type][] = ['account' => $account, 'amount' => $amount];
                $total[$account->type] += $amount;
            }
        }
        $earnings = self::statement($sums)['net']; // jumlah yang sama dipakai ulang: satu agregat, bukan dua

        return ['asset' => $out['asset'], 'liability' => $out['liability'], 'equity' => $out['equity'], 'earnings' => $earnings, 'assets' => round($total['asset'], 2), 'liabilities' => round($total['liability'], 2), 'equities' => round($total['equity'] + $earnings, 2)];
    }

    /**
     * Buku besar satu akun: saldo awal lalu tiap baris dengan saldo berjalan (positif = sisi normal akun).
     *
     * @return array{opening: float, rows: list<array{journal: Journal, line: JournalLine, balance: float}>, closing: float}
     */
    public static function ledger(Account $account, CarbonInterface $from, CarbonInterface $to): array
    {
        $sign = $account->isDebitNormal() ? 1 : -1;
        $before = self::sums(null, $from->copy()->subDay())[$account->id] ?? ['debit' => 0, 'credit' => 0];
        $balance = round($sign * ($before['debit'] - $before['credit']), 2);
        $opening = $balance;
        $rows = [];
        // Urut dan saring di SQL (dulu semua baris dimuat lalu diurutkan di PHP); satu akun, satu rentang.
        $lines = JournalLine::query()->select('journal_lines.*')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.account_id', $account->id)->where('journals.date', '>=', $from->toDateString())->where('journals.date', '<=', $to->toDateString())
            ->orderBy('journals.date')->orderBy('journal_lines.journal_id')->orderBy('journal_lines.id')->with('journal')->get();
        foreach ($lines as $line) {
            $balance = round($balance + $sign * ($line->debit - $line->credit), 2);
            $rows[] = ['journal' => $line->journal, 'line' => $line, 'balance' => $balance];
        }

        return ['opening' => $opening, 'rows' => $rows, 'closing' => $balance];
    }

    /** Saldo satu akun sampai tanggal tertentu, positif di sisi normal akunnya. */
    public static function balance(Account $account, ?CarbonInterface $asOf = null): float
    {
        $sum = self::sums(null, $asOf)[$account->id] ?? ['debit' => 0, 'credit' => 0];

        return round(($account->isDebitNormal() ? 1 : -1) * ($sum['debit'] - $sum['credit']), 2);
    }
}
