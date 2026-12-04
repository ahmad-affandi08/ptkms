<?php

namespace App\Filament\Resources\AccountResource\Pages;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Chart;
use App\Filament\Resources\AccountResource;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;

class ManageAccounts extends ManageRecords
{
    protected static string $resource = AccountResource::class;

    private const TYPE_WORDS = [
        'asset' => 'asset', 'aset' => 'asset', 'harta' => 'asset', 'liability' => 'liability', 'kewajiban' => 'liability', 'utang' => 'liability', 'hutang' => 'liability',
        'equity' => 'equity', 'ekuitas' => 'equity', 'modal' => 'equity', 'revenue' => 'revenue', 'pendapatan' => 'revenue', 'penjualan' => 'revenue',
        'cogs' => 'cogs', 'hpp' => 'cogs', 'harga pokok' => 'cogs', 'expense' => 'expense', 'beban' => 'expense', 'biaya' => 'expense',
    ];

    public function mount(): void
    {
        parent::mount();
        Chart::ensure();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('import')->label('Tempel daftar')->icon('heroicon-o-clipboard-document-list')->color('gray')
                ->visible(fn () => AccountResource::canCreate())
                ->modalDescription('Satu akun per baris: kode; nama; jenis; kas/bank (opsional, isi "kas"). Jenis: aset, kewajiban, ekuitas, pendapatan, hpp, atau beban. Contoh dari ekspor Accurate: 1-1100; Bank BCA; aset; kas. Kode yang sudah ada dilewati.')
                ->schema([Textarea::make('list')->label('Daftar akun')->rows(12)->required()])
                ->action(function (array $data) {
                    $added = 0;
                    $skipped = [];
                    foreach (preg_split('/\R/', trim($data['list'])) ?: [] as $n => $line) {
                        $cells = array_map('trim', preg_split('/[;\t]/', $line) ?: []);
                        if (count($cells) < 3 || $cells[0] === '') {
                            $line !== '' && $skipped[] = 'baris '.($n + 1);

                            continue;
                        }
                        $type = self::TYPE_WORDS[mb_strtolower($cells[2])] ?? null;
                        if (! $type || Account::where('code', $cells[0])->exists()) {
                            $skipped[] = $cells[0];

                            continue;
                        }
                        Account::create(['code' => $cells[0], 'name' => $cells[1], 'type' => $type, 'is_bank' => in_array(mb_strtolower($cells[3] ?? ''), ['kas', 'bank', 'ya', '1'], true)]);
                        $added++;
                    }
                    Notification::make()->title("$added akun ditambahkan")->body($skipped ? 'Dilewati: '.implode(', ', array_slice($skipped, 0, 15)) : null)->color($skipped ? 'warning' : 'success')->send();
                }),
            CreateAction::make(),
        ];
    }
}
