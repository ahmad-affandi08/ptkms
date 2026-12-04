<?php

namespace App\Filament\Resources;

use App\Domain\Accounting\Models\Account;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\InvoicePayment;
use App\Filament\Resources\SupplierPaymentResource\Pages\CreateSupplierPayment;
use App\Filament\Resources\SupplierPaymentResource\Pages\ListSupplierPayments;
use App\Filament\Resources\SupplierPaymentResource\Pages\ViewSupplierPayment;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Closure;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Pembayaran ke pemasok: diajukan oleh yang mencatat utang, dibayarkan setelah disetujui orang lain. */
class SupplierPaymentResource extends Resource
{
    protected static ?string $model = SupplierPayment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static string|UnitEnum|null $navigationGroup = 'Utang Usaha';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Pembayaran Pemasok';

    protected static ?string $pluralModelLabel = 'Pembayaran Pemasok';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pembelian.lihat', 'hutang.kelola', 'hutang.setujui']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('hutang.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $count = SupplierPayment::where('status', 'pending')->get()->filter(fn (SupplierPayment $p) => $p->canDecideBy($user))->count();

        return $count ? (string) $count : null;
    }

    /** @return array<int, string> */
    private static function billOptions(Get $get): array
    {
        return SupplierBill::open()->where('supplier_id', $get('../../supplier_id'))->orderBy('due_date')->get()
            ->mapWithKeys(fn (SupplierBill $b) => [$b->id => "{$b->number} · faktur {$b->supplier_invoice_no} · sisa ".Money::rp($b->outstanding()).' · jatuh tempo '.$b->due_date->format('d/m/Y')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('supplier_id')->label('Pemasok')->required()->searchable()->preload()->live()
                ->options(fn () => Supplier::orderBy('name')->pluck('name', 'id')->all())->afterStateUpdated(fn (Set $set) => $set('allocations', [])),
            DatePicker::make('paid_on')->label('Tanggal bayar')->default(now())->required(),
            Select::make('method')->label('Cara bayar')->options(InvoicePayment::METHODS)->default('transfer')->required(),
            Select::make('account_id')->label('Dibayar dari akun kas/bank')->placeholder('Otomatis menurut cara bayar')->options(fn () => Account::usable()->where('is_bank', true)->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all()),
            TextInput::make('reference')->label('Referensi (no. transfer / giro)'),
            Repeater::make('allocations')->relationship()->label('Tagihan yang dibayar')->columnSpanFull()->minItems(1)->defaultItems(1)->addActionLabel('Tambah tagihan')->columns(['default' => 1, 'sm' => 3])->schema([
                Select::make('supplier_bill_id')->label('Tagihan')->required()->live()->columnSpan(['sm' => 2])->disableOptionsWhenSelectedInSiblingRepeaterItems()
                    ->options(fn (Get $get) => self::billOptions($get))
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('amount', $state ? SupplierBill::find((int) $state)?->outstanding() : null)),
                TextInput::make('amount')->label('Jumlah (Rp)')->numeric()->minValue(1)->required()
                    ->rule(fn (Get $get) => function (string $attribute, mixed $value, Closure $fail) use ($get) {
                        $bill = SupplierBill::find((int) $get('supplier_bill_id'));
                        $bill && (float) $value - $bill->outstanding() > 0.005 && $fail('Melebihi sisa tagihan ('.Money::rp($bill->outstanding()).').');
                    }),
            ]),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('supplier'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable(),
                TextColumn::make('supplier.name')->label('Pemasok')->searchable(),
                TextColumn::make('paid_on')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('amount')->label('Jumlah')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd(),
                TextColumn::make('method')->label('Cara')->formatStateUsing(fn ($state) => InvoicePayment::METHODS[$state] ?? $state)->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'paid' => 'success', 'pending' => 'warning', default => 'gray'
                })->formatStateUsing(fn ($state) => SupplierPayment::STATUSES[$state] ?? $state),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(SupplierPayment::STATUSES), SelectFilter::make('supplier_id')->label('Pemasok')->searchable()->relationship('supplier', 'name')])
            ->recordActions([ViewAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        return [
            Action::make('approve')->label('Setujui dan bayar')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                ->modalDescription('Tagihan diperiksa ulang dan ditandai terbayar. Pastikan transfer atau giro sudah Anda siapkan sesuai rekening pemasok.')
                ->visible(fn (SupplierPayment $r) => $r->canDecideBy(auth()->user()))
                ->action(function (SupplierPayment $r) {
                    try {
                        $r->approve(auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Tidak bisa disetujui')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title('Pembayaran disetujui')->send();
                }),
            Action::make('cancel')->label('Batalkan')->icon('heroicon-o-x-circle')->color('danger')->schema([TextInput::make('reason')->label('Alasan')->required()])
                ->visible(fn (SupplierPayment $r) => $r->status === 'pending' && ($r->created_by === auth()->id() || auth()->user()->can('hutang.setujui')))
                ->action(function (SupplierPayment $r, array $data) {
                    try {
                        $r->cancel(auth()->user(), $data['reason']);
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListSupplierPayments::route('/'), 'create' => CreateSupplierPayment::route('/create'), 'view' => ViewSupplierPayment::route('/{record}')];
    }
}
