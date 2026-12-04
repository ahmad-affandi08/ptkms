<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Support\Reports;

class BalanceSheet extends ReportPage
{
    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Neraca';

    protected static ?string $title = 'Neraca';

    protected bool $asOfOnly = true;

    protected function body(): string
    {
        return 'filament.reports.balance-sheet';
    }

    protected function data(): array
    {
        return ['report' => Reports::balanceSheet($this->toDate())];
    }

    protected function csvRows(): array
    {
        $report = Reports::balanceSheet($this->toDate());
        $rows = [['Kelompok', 'Kode', 'Akun', 'Jumlah']];
        foreach (['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas'] as $key => $label) {
            foreach ($report[$key] as $r) {
                $rows[] = [$label, $r['account']->code, $r['account']->name, $r['amount']];
            }
        }
        $rows[] = ['Ekuitas', '', 'Laba berjalan (belum ditutup)', $report['earnings']];
        $rows[] = ['Total aset', '', '', $report['assets']];
        $rows[] = ['Total kewajiban + ekuitas', '', '', round($report['liabilities'] + $report['equities'], 2)];

        return $rows;
    }
}
