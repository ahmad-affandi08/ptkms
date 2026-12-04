<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Reports;

class GeneralLedger extends ReportPage
{
    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Buku Besar';

    protected static ?string $title = 'Buku Besar';

    public ?int $accountId = null;

    private function account(): ?Account
    {
        return $this->accountId ? Account::find($this->accountId) : null;
    }

    protected function body(): string
    {
        return 'filament.reports.ledger';
    }

    protected function data(): array
    {
        $account = $this->account();

        return ['account' => $account, 'ledger' => $account ? Reports::ledger($account, $this->fromDate(), $this->toDate()) : null, 'hasAccountFilter' => true, 'accounts' => Account::orderBy('code')->get()];
    }

    protected function csvRows(): array
    {
        $account = $this->account();
        $rows = [['Tanggal', 'Nomor jurnal', 'Keterangan', 'Debit', 'Kredit', 'Saldo']];
        if ($account) {
            $ledger = Reports::ledger($account, $this->fromDate(), $this->toDate());
            $rows[] = ['', '', 'Saldo awal', '', '', $ledger['opening']];
            foreach ($ledger['rows'] as $r) {
                $rows[] = [$r['journal']->date->toDateString(), $r['journal']->number, $r['journal']->description, $r['line']->debit, $r['line']->credit, $r['balance']];
            }
        }

        return $rows;
    }
}
