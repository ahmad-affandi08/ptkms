<?php

namespace App\Domain\Accounting;

use App\Admin\DomainProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Dashboard;
use App\Domain\Accounting\Support\Reports;
use App\Models\User;
use App\Support\Biz;
use App\Support\Money;
use Illuminate\Support\Facades\Cache;

/** Domain Akuntansi (jurnal, bagan akun, laporan) dan Keuangan (voucher pembayaran bank). */
class AccountingServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'accounting';
    }

    public function nav(): array
    {
        $read = ['akuntansi.lihat'];

        return [
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Jurnal', 'route' => 'admin.accounting.journals.index', 'icon' => 'book', 'can' => $read, 'sort' => 2],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Buku Besar', 'route' => 'admin.accounting.general-ledger.index', 'icon' => 'books', 'can' => $read, 'sort' => 3],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Neraca Saldo', 'route' => 'admin.accounting.trial-balance.index', 'icon' => 'scale', 'can' => $read, 'sort' => 4],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Laba Rugi', 'route' => 'admin.accounting.income-statement.index', 'icon' => 'report-money', 'can' => $read, 'sort' => 5],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Neraca', 'route' => 'admin.accounting.balance-sheet.index', 'icon' => 'chart-bar', 'can' => $read, 'sort' => 6],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Bagan Akun', 'route' => 'admin.accounting.accounts.index', 'icon' => 'list-details', 'can' => ['akuntansi.lihat', 'akuntansi.pengaturan'], 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Aset Tetap', 'route' => 'admin.accounting.fixed-assets.index', 'icon' => 'package', 'can' => ['akuntansi.lihat', 'aset.kelola'], 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Rekonsiliasi Bank', 'route' => 'admin.accounting.bank-reconciliations.index', 'icon' => 'arrows-exchange', 'can' => $read, 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Anggaran', 'route' => 'admin.accounting.budgets.index', 'icon' => 'wallet', 'can' => $read, 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Realisasi Anggaran', 'route' => 'admin.accounting.budget-report.index', 'icon' => 'chart-bar', 'can' => $read, 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Mata Uang & Kurs', 'route' => 'admin.accounting.currencies.index', 'icon' => 'coin', 'can' => $read, 'sort' => 7],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Rekap PPN', 'route' => 'admin.accounting.vat.index', 'icon' => 'receipt-2', 'can' => $read, 'sort' => 8],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Pemeriksaan Buku', 'route' => 'admin.accounting.reconciliation.index', 'icon' => 'checklist', 'can' => $read, 'sort' => 8],
            ['group' => 'Keuangan & Akuntansi', 'label' => 'Aturan Akuntansi', 'route' => 'admin.accounting.settings.edit', 'icon' => 'adjustments-horizontal', 'can' => ['akuntansi.pengaturan'], 'sort' => 9],
            [
                'group' => 'Keuangan & Akuntansi', 'label' => 'Voucher Pembayaran', 'route' => 'admin.accounting.finance-vouchers.index', 'icon' => 'cash', 'can' => self::VOUCHER_PERMISSIONS, 'sort' => 1,
                'badge' => function (User $user): int {
                    $waiting = array_keys(array_filter(['submitted' => $user->can('voucher.periksa'), 'approved' => $user->can('voucher.tandatangan')]));

                    return $waiting ? FinanceVoucher::visibleTo($user)->whereIn('status', $waiting)->count() : 0;
                },
            ],
        ];
    }

    /** Izin yang membuka menu Keuangan (sama dengan User::canViewFinance). */
    public const VOUCHER_PERMISSIONS = ['voucher.buat', 'voucher.periksa', 'voucher.tandatangan', 'voucher.lihat-semua'];

    public function stats(User $user): array
    {
        $sections = [];

        if ($user->can('akuntansi.lihat')) {
            ['month' => $month, 'cash' => $cash] = Cache::remember(Dashboard::STATS_CACHE_KEY, 60, fn () => [
                'month' => Reports::incomeStatement(Biz::today()->startOfMonth(), Biz::today()),
                'cash' => Account::where('is_bank', true)->get()->sum(fn (Account $a) => Reports::balance($a)),
            ]);
            $sections['Keuangan bulan ini'] = [
                ['label' => 'Kas dan bank', 'value' => Money::rp($cash), 'url' => route('admin.accounting.balance-sheet.index')],
                ['label' => 'Pendapatan', 'value' => Money::rp((float) collect($month['revenue'])->sum('amount')), 'url' => route('admin.accounting.income-statement.index')],
                ['label' => 'Laba (rugi) bersih', 'value' => Money::rp($month['net']), 'color' => $month['net'] < 0 ? 'danger' : 'success', 'url' => route('admin.accounting.income-statement.index')],
            ];
        }

        if ($user->canViewFinance()) {
            $vouchers = fn () => FinanceVoucher::visibleTo($user);
            $signed = $vouchers()->where('status', 'signed');
            $months = collect(range(5, 0))->map(fn ($i) => Biz::today()->subMonths($i)->startOfMonth());
            $counts = $vouchers()->where('created_at', '>=', $months->first())->pluck('created_at')->countBy(fn ($date) => $date->format('Y-m'));
            $url = route('admin.accounting.finance-vouchers.index');

            $sections['Voucher pembayaran'] = [
                ['label' => 'Total pengeluaran', 'value' => Money::rp((float) $signed->sum('total_amount')), 'description' => 'Voucher selesai', 'url' => $url],
                ['label' => 'Total pengajuan', 'value' => $vouchers()->count(), 'description' => 'Semua voucher', 'url' => $url],
                ['label' => 'Pending', 'value' => $vouchers()->whereNotIn('status', ['signed', 'rejected'])->count(), 'description' => 'Belum selesai', 'color' => 'warning', 'url' => $url],
                ['label' => 'Selesai', 'value' => (clone $signed)->count(), 'description' => 'Sudah ditandatangani', 'color' => 'success', 'url' => $url],
                ['label' => 'Ditolak', 'value' => $vouchers()->where('status', 'rejected')->count(), 'color' => 'danger', 'url' => $url],
                ['label' => 'Pengajuan voucher per bulan', 'value' => $counts[$months->last()->format('Y-m')] ?? 0, 'description' => $months->map(fn ($m) => $m->format('M').': '.($counts[$m->format('Y-m')] ?? 0))->implode(' · '), 'url' => $url],
            ];
        }

        return $sections;
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
