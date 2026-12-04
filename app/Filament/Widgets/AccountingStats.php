<?php

namespace App\Filament\Widgets;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Reports;
use App\Filament\Pages\Accounting\BalanceSheet;
use App\Filament\Pages\Accounting\IncomeStatement;
use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class AccountingStats extends StatsOverviewWidget
{
    // Tanpa lazy: lihat FinanceStats.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'Keuangan bulan ini';

    public static function canView(): bool
    {
        return auth()->user()?->can('akuntansi.lihat') ?? false;
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $month = Reports::incomeStatement(today()->startOfMonth(), today());
        $cash = Account::where('is_bank', true)->get()->sum(fn (Account $a) => Reports::balance($a));

        return [
            Stat::make('Kas dan bank', Money::rp($cash))->url(BalanceSheet::getUrl()),
            Stat::make('Pendapatan', Money::rp((float) collect($month['revenue'])->sum('amount')))->url(IncomeStatement::getUrl()),
            Stat::make('Laba (rugi) bersih', Money::rp($month['net']))->color($month['net'] < 0 ? 'danger' : 'success')->url(IncomeStatement::getUrl()),
        ];
    }
}
