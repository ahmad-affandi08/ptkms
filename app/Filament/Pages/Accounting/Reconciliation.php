<?php

namespace App\Filament\Pages\Accounting;

use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Invoice;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\DB;

/** Memeriksa buku besar terhadap buku pembantu (faktur, tagihan, stok). Selisih berarti ada yang belum dijurnalkan atau saldo awal belum dimasukkan. */
class Reconciliation extends ReportPage
{
    protected static ?int $navigationSort = 7;

    protected bool $noRange = true;

    protected static ?string $navigationLabel = 'Pemeriksaan Buku';

    protected static ?string $title = 'Pemeriksaan Buku';

    protected function body(): string
    {
        return 'filament.reports.reconciliation';
    }

    /** @return list<array{label: string, ledger: float, subledger: float, note: string}> */
    private function checks(): array
    {
        $stock = (float) DB::table('stock_movements')->join('items', 'items.id', '=', 'stock_movements.item_id')->sum(DB::raw('stock_movements.qty * items.avg_cost'));

        return [
            ['label' => 'Piutang usaha', 'ledger' => Reports::balance(AccountingSettings::account('receivable')),
                'subledger' => round((float) Invoice::where('status', 'issued')->get()->sum(fn (Invoice $i) => $i->outstanding()), 2), 'note' => 'Buku besar vs sisa tagihan semua faktur'],
            ['label' => 'Utang usaha', 'ledger' => Reports::balance(AccountingSettings::account('payable')),
                'subledger' => round((float) SupplierBill::whereIn('status', ['open', 'hold'])->get()->sum(fn (SupplierBill $b) => $b->outstanding()), 2), 'note' => 'Buku besar vs sisa semua tagihan pemasok'],
            ['label' => 'Persediaan', 'ledger' => Reports::balance(AccountingSettings::account('inventory')),
                'subledger' => round($stock, 2), 'note' => 'Buku besar vs jumlah stok x harga pokok rata-rata saat ini (selisih kecil wajar bila harga pokok bergeser)'],
        ];
    }

    protected function data(): array
    {
        $pending = Ledger::pending();

        return ['checks' => $this->checks(), 'pending' => array_map('count', $pending), 'start' => AccountingSettings::startDate(), 'locked' => AccountingSettings::lockedUntil()];
    }

    protected function csvRows(): array
    {
        return [['Pemeriksaan', 'Buku besar', 'Buku pembantu', 'Selisih'], ...array_map(fn ($c) => [$c['label'], $c['ledger'], $c['subledger'], round($c['ledger'] - $c['subledger'], 2)], $this->checks())];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backfill')->label('Jurnalkan dokumen yang belum')->icon('heroicon-o-play')->requiresConfirmation()
                ->modalDescription('Dokumen aktif bertanggal pada atau setelah tanggal mulai yang belum punya jurnal akan dijurnalkan. Aman diulang.')
                ->visible(fn () => auth()->user()->can('akuntansi.pengaturan'))
                ->action(function () {
                    try {
                        $done = Ledger::backfill();
                    } catch (\DomainException $e) {
                        Notification::make()->danger()->title('Gagal menjurnalkan')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title($done ? array_sum($done).' dokumen dijurnalkan' : 'Tidak ada yang perlu dijurnalkan')->body(collect($done)->map(fn ($n, $l) => "$l: $n")->implode(', ') ?: null)->send();
                }),
            ...parent::getHeaderActions(),
        ];
    }
}
