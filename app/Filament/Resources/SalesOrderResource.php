<?php

namespace App\Filament\Resources;

use App\Domain\Sales\Models\SalesOrder;
use App\Filament\Resources\SalesOrderResource\Pages\ListSalesOrders;
use App\Filament\Resources\SalesOrderResource\Pages\ViewSalesOrder;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Pesanan dibuat dari penawaran yang diterima (Penawaran › Diterima pelanggan), supaya batas diskon tidak terlewati. */
class SalesOrderResource extends Resource
{
    protected static ?string $model = SalesOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingCart;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Pesanan Penjualan';

    protected static ?string $pluralModelLabel = 'Pesanan Penjualan';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'pengiriman.kelola', 'faktur.kelola']);
    }

    public static function canCreate(): bool
    {
        return false;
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

    /** Sales melihat pesanan miliknya; gudang dan keuangan melihat semuanya karena mereka mengirim dan menagih. */
    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $ids = $user->canAny(['pengiriman.kelola', 'faktur.kelola']) ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereIn('owner_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Placeholder::make('customer')->label('Pelanggan')->content(fn (?SalesOrder $record) => $record?->customer->name),
            Placeholder::make('quotation')->label('Dari penawaran')->content(fn (?SalesOrder $record) => $record?->quotation()->value('number') ?? '—'),
            TextInput::make('customer_po_no')->label('No. PO pelanggan'),
            DatePicker::make('customer_po_date')->label('Tanggal PO'),
            Textarea::make('delivery_address')->label('Alamat pengiriman')->rows(2)->columnSpanFull(),
            Repeater::make('lines')->relationship()->label('Barang & jasa')->columnSpanFull()->addable(false)->deletable(false)->reorderable(false)->columns(['default' => 2, 'sm' => 6])->schema([
                TextInput::make('description')->label('Deskripsi')->columnSpan(['default' => 2, 'sm' => 2]),
                TextInput::make('qty')->label('Dipesan'),
                TextInput::make('qty_delivered')->label('Terkirim'),
                TextInput::make('qty_invoiced')->label('Difakturkan'),
                TextInput::make('unit_price')->label('Harga satuan'),
            ])->disabled(),
            Placeholder::make('totals')->label('Total')->content(fn (?SalesOrder $record) => $record ? 'Subtotal '.Money::rp($record->subtotal).' · PPN '.Money::rp($record->tax_total).' · Total '.Money::rp($record->total) : '—')->columnSpanFull(),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'owner']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable()->description(fn (SalesOrder $r) => $r->customer_po_no ? 'PO '.$r->customer_po_no : null),
                TextColumn::make('customer.name')->label('Pelanggan')->searchable(),
                TextColumn::make('total')->label('Total')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd()->sortable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'closed' => 'success', 'delivered' => 'info', 'partial' => 'warning', 'cancelled' => 'danger', default => 'gray'
                })->formatStateUsing(fn ($state) => SalesOrder::STATUSES[$state] ?? $state),
                TextColumn::make('order_date')->label('Tanggal')->date('d M Y')->toggleable(),
                TextColumn::make('owner.name')->label('Sales')->placeholder('—')->toggleable(),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(SalesOrder::STATUSES)])
            ->recordActions([ViewAction::make()]);
    }

    /** @return list<Action> */
    public static function actions(): array
    {
        return [
            Action::make('deliver')->label('Buat surat jalan')->icon('heroicon-o-truck')->color('success')
                ->visible(fn (SalesOrder $r) => in_array($r->status, ['confirmed', 'partial'], true) && auth()->user()->can('pengiriman.kelola'))
                ->url(fn (SalesOrder $r) => DeliveryOrderResource::getUrl('create', ['order' => $r->id])),
            Action::make('edit')->label('Ubah PO / alamat')->icon('heroicon-o-pencil-square')->color('gray')
                ->visible(fn (SalesOrder $r) => $r->status !== 'cancelled' && auth()->user()->canAny(['penjualan.kelola', 'pengiriman.kelola']))
                ->fillForm(fn (SalesOrder $r) => $r->only(['customer_po_no', 'customer_po_date', 'delivery_address', 'notes']))
                ->schema([TextInput::make('customer_po_no')->label('No. PO pelanggan'), DatePicker::make('customer_po_date')->label('Tanggal PO'), Textarea::make('delivery_address')->label('Alamat pengiriman')->rows(2), Textarea::make('notes')->label('Catatan')->rows(2)])
                ->action(fn (SalesOrder $r, array $data) => $r->update($data)),
            Action::make('cancel')->label('Batalkan')->color('danger')->requiresConfirmation()
                ->visible(fn (SalesOrder $r) => $r->status === 'confirmed' && auth()->user()->canAny(['penjualan.kelola', 'penjualan.diskon-bebas']))
                ->action(function (SalesOrder $r) {
                    try {
                        $r->cancel();
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();
                    }
                }),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListSalesOrders::route('/'), 'view' => ViewSalesOrder::route('/{record}')];
    }
}
