<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Reports;

class TrialBalance extends ReportPage
{
    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Neraca Saldo';

    protected static ?string $title = 'Neraca Saldo';

    protected function body(): string
    {
        return 'filament.reports.trial-balance';
    }

    protected function data(): array
    {
        $rows = Reports::trialBalance($this->fromDate(), $this->toDate());

        return ['rows' => $rows, 'types' => Account::TYPES, 'debit' => array_sum(array_map(fn ($r) => max($r['closing'], 0), $rows)), 'credit' => array_sum(array_map(fn ($r) => max(-$r['closing'], 0), $rows))];
    }

    protected function csvRows(): array
    {
        $rows = [['Kode', 'Akun', 'Saldo awal (D+/K-)', 'Mutasi debit', 'Mutasi kredit', 'Saldo akhir debit', 'Saldo akhir kredit']];
        foreach (Reports::trialBalance($this->fromDate(), $this->toDate()) as $r) {
            $rows[] = [$r['account']->code, $r['account']->name, $r['opening'], $r['debit'], $r['credit'], max($r['closing'], 0), max(-$r['closing'], 0)];
        }

        return $rows;
    }
}
