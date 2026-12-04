<?php

namespace App\Domain\Accounting\Console;

use App\Domain\Accounting\Support\Ledger;
use Illuminate\Console\Command;

class AccountingBackfill extends Command
{
    protected $signature = 'accounting:backfill';

    protected $description = 'Jurnalkan dokumen aktif yang belum berjurnal (pada atau setelah tanggal mulai pencatatan)';

    public function handle(): int
    {
        $done = Ledger::backfill();
        $done ? collect($done)->each(fn ($n, $label) => $this->line("$label: $n")) : $this->info('Tidak ada dokumen yang perlu dijurnalkan.');

        return self::SUCCESS;
    }
}
