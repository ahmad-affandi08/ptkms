<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Support\Reports;

class IncomeStatement extends ReportPage
{
    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Laba Rugi';

    protected static ?string $title = 'Laba Rugi';

    protected function body(): string
    {
        return 'filament.reports.income-statement';
    }

    protected function data(): array
    {
        return ['report' => Reports::incomeStatement($this->fromDate(), $this->toDate())];
    }

    protected function csvRows(): array
    {
        $report = Reports::incomeStatement($this->fromDate(), $this->toDate());
        $rows = [['Kelompok', 'Kode', 'Akun', 'Jumlah']];
        foreach (['revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'] as $key => $label) {
            foreach ($report[$key] as $r) {
                $rows[] = [$label, $r['account']->code, $r['account']->name, $r['amount']];
            }
        }
        $rows[] = ['Laba kotor', '', '', $report['gross']];
        $rows[] = ['Laba bersih', '', '', $report['net']];

        return $rows;
    }
}
