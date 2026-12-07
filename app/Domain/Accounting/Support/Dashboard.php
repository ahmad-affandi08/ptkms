<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/** Isi dasbor Akuntansi dan Keuangan bagi satu pengguna (kontrak: docs/ARCHITECTURE.md bagian 4.9). */
final class Dashboard
{
    /** Dihapus oleh Journal saat jurnal baru terbentuk. */
    public const CACHE_KEY = 'dash.accounting';

    public const STATS_CACHE_KEY = 'dash.accounting.stats';

    private const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    /** @return array{kpis?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, charts?: list<array<string, mixed>>} */
    public static function for(User $user): array
    {
        $out = [];

        if ($user->can('akuntansi.lihat')) {
            // Angka perusahaan (bukan per pengguna), tidak berubah antar-muat: simpan 60 detik; dihapus saat ada jurnal baru (Journal::booted).
            [$series, $kpis] = Cache::remember(self::CACHE_KEY, 60, function () {
                $series = self::monthly();

                return [$series, self::kpis($series)];
            });
            $out['kpis'] = $kpis;
            $out['charts'] = [[
                'key' => 'pendapatan-biaya', 'title' => 'Pendapatan dan biaya 6 bulan terakhir', 'type' => 'line', 'x' => 'bulan',
                'series' => [['name' => 'pendapatan', 'label' => 'Pendapatan', 'color' => 'green'], ['name' => 'biaya', 'label' => 'Biaya', 'color' => 'red']],
                'data' => array_values($series), 'money' => true, 'url' => route('admin.accounting.income-statement.index'),
                'note' => 'Biaya = harga pokok + beban, dari jurnal.',
            ]];
        }

        if ($user->canViewFinance() && $tasks = self::voucherTasks($user)) {
            $out['tasks'] = $tasks;
        }

        return $out;
    }

    /**
     * Pendapatan dan biaya per bulan (6 bulan terakhir, termasuk bulan ini) dengan satu query agregat; bulan kosong bernilai 0.
     *
     * @return array<string, array{bulan: string, pendapatan: float, biaya: float}> dikunci Y-m
     */
    private static function monthly(): array
    {
        $first = Biz::today()->startOfMonth()->subMonths(5);
        $rows = DB::table('journal_lines as l')->join('journals as j', 'j.id', '=', 'l.journal_id')->join('accounts as a', 'a.id', '=', 'l.account_id')
            ->whereIn('a.type', ['revenue', 'cogs', 'expense'])->where('j.date', '>=', $first->toDateString())->where('j.date', '<=', Biz::today()->toDateString())
            ->groupByRaw("DATE_FORMAT(j.date, '%Y-%m'), a.type")
            ->selectRaw("DATE_FORMAT(j.date, '%Y-%m') as ym, a.type, SUM(l.debit) as d, SUM(l.credit) as c")->get();

        $revenue = $cost = [];
        foreach ($rows as $row) {
            $row->type === 'revenue'
                ? $revenue[$row->ym] = ($revenue[$row->ym] ?? 0) + $row->c - $row->d
                : $cost[$row->ym] = ($cost[$row->ym] ?? 0) + $row->d - $row->c;
        }

        $series = [];
        for ($i = 0; $i < 6; $i++) {
            $month = $first->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $series[$key] = ['bulan' => self::MONTHS[$month->month - 1], 'pendapatan' => round((float) ($revenue[$key] ?? 0), 2), 'biaya' => round((float) ($cost[$key] ?? 0), 2)];
        }

        return $series;
    }

    /**
     * @param  array<string, array{bulan: string, pendapatan: float, biaya: float}>  $series
     * @return list<array<string, mixed>>
     */
    private static function kpis(array $series): array
    {
        $month = Reports::incomeStatement(Biz::today()->startOfMonth(), Biz::today());
        $revenue = (float) collect($month['revenue'])->sum('amount');
        $cash = (float) collect(Reports::balanceSheet(Biz::today())['asset'])->filter(fn (array $row) => $row['account']->is_bank)->sum('amount');
        $previous = array_values($series)[4]['pendapatan'];
        $change = $previous > 0 ? (int) round(($revenue - $previous) / $previous * 100) : null;
        $net = $month['net'];

        return [
            ['label' => 'Kas dan bank', 'value' => Money::rp($cash), 'url' => route('admin.accounting.balance-sheet.index'), 'priority' => 1],
            array_filter([
                'label' => 'Pendapatan bulan ini', 'value' => Money::rp($revenue), 'url' => route('admin.accounting.income-statement.index'), 'priority' => 2,
                'hint' => $change === null ? null : sprintf('%s%d%% dibanding bulan lalu', $change >= 0 ? '+' : '', $change),
            ], fn ($v) => $v !== null),
            array_filter([
                'label' => 'Laba (rugi) bersih bulan ini', 'value' => Money::rp($net), 'url' => route('admin.accounting.income-statement.index'), 'priority' => 5,
                'tone' => $net > 0 ? 'good' : ($net < 0 ? 'bad' : null),
            ], fn ($v) => $v !== null),
        ];
    }

    /**
     * Voucher yang menunggu pengguna ini; syaratnya sama dengan FinanceVoucher::canReviewBy / canSignBy.
     *
     * @return list<array<string, mixed>>
     */
    private static function voucherTasks(User $user): array
    {
        $tasks = [];
        $vouchers = fn (string $status) => FinanceVoucher::visibleTo($user)->where('status', $status)->where('maker_id', '!=', $user->id);

        if ($user->can('voucher.periksa') && ($count = $vouchers('submitted')->count()) > 0) {
            $tasks[] = ['label' => 'Voucher menunggu pemeriksaan Anda', 'count' => $count, 'tone' => 'warn', 'url' => route('admin.accounting.finance-vouchers.index', ['filters' => ['status' => 'submitted']])];
        }
        if ($user->can('voucher.tandatangan') && ($count = $vouchers('approved')->where('checker_id', '!=', $user->id)->count()) > 0) {
            $tasks[] = ['label' => 'Voucher menunggu tanda tangan Anda', 'count' => $count, 'tone' => 'warn', 'url' => route('admin.accounting.finance-vouchers.index', ['filters' => ['status' => 'approved']])];
        }

        return $tasks;
    }
}
