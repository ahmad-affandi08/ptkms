<?php

namespace App\Filament\Resources\InvoiceResource\RelationManagers;

use App\Domain\Accounting\Models\Account;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Support\Money;
use DomainException;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class PaymentsRelationManager extends RelationManager
{
    protected static string $relationship = 'payments';

    protected static ?string $title = 'Pembayaran';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    private function invoice(): Invoice
    {
        return Invoice::whereKey($this->getOwnerRecord()->getKey())->firstOrFail();
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('paid_on')->label('Tanggal')->date('d M Y'),
            TextColumn::make('amount')->label('Jumlah')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd(),
            TextColumn::make('method')->label('Cara')->formatStateUsing(fn ($state) => InvoicePayment::METHODS[$state] ?? $state),
            TextColumn::make('reference')->label('Referensi')->placeholder('—'),
        ])->headerActions([
            Action::make('pay')->label('Catat pembayaran')->icon('heroicon-o-plus')
                ->visible(fn () => auth()->user()->can('faktur.kelola') && $this->invoice()->status === 'issued' && $this->invoice()->outstanding() > 0)
                ->schema(fn () => [
                    TextInput::make('amount')->label('Jumlah (Rp)')->numeric()->required()->default($this->invoice()->outstanding())->minValue(1),
                    DatePicker::make('paid_on')->label('Tanggal bayar')->default(now())->required()->maxDate(now()),
                    Select::make('method')->label('Cara')->options(InvoicePayment::METHODS)->default('transfer')->required(),
                    Select::make('account_id')->label('Masuk ke akun kas/bank')->placeholder('Otomatis menurut cara bayar')->options(fn () => Account::usable()->where('is_bank', true)->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
                    TextInput::make('reference')->label('Referensi (no. transfer / giro)'),
                ])
                ->action(function (array $data) {
                    $invoice = $this->invoice();
                    try {
                        $invoice->recordPayment((float) $data['amount'], Carbon::parse($data['paid_on']), $data['method'], $data['reference'] ?? null, auth()->user(), $data['account_id'] ?? null);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Pembayaran ditolak')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title('Pembayaran dicatat')->send();
                }),
        ])->paginated(false);
    }
}
