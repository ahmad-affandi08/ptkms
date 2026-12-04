<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Filament\Resources\DeliveryOrderResource\Pages\CreateDeliveryOrder;
use App\Filament\Resources\DeliveryOrderResource\Pages\EditDeliveryOrder;
use App\Filament\Resources\DeliveryOrderResource\Pages\ListDeliveryOrders;
use App\Filament\Resources\DeliveryOrderResource\Pages\ViewDeliveryOrder;
use App\Models\User;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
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

class DeliveryOrderResource extends Resource
{
    protected static ?string $model = DeliveryOrder::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Surat Jalan';

    protected static ?string $pluralModelLabel = 'Surat Jalan';

    protected static ?string $recordTitleAttribute = 'number';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pengiriman.kelola', 'penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim', 'faktur.kelola', 'stok.lihat']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('pengiriman.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('pengiriman.kelola') && $record->getAttribute('status') === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()->can('pengiriman.kelola') && $record->getAttribute('status') === 'draft';
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $user = auth()->user();
        $ids = $user->canAny(['pengiriman.kelola', 'faktur.kelola', 'stok.lihat']) ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereHas('order', fn ($o) => $o->whereIn('owner_id', $ids)));
    }

    /**
     * Baris surat jalan dari sisa pesanan yang belum terkirim.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function linesFor(?int $orderId): array
    {
        $order = $orderId ? SalesOrder::with('lines')->find($orderId) : null;

        return $order ? $order->lines->filter(fn (SalesOrderLine $l) => $l->remainingToDeliver() > 0)->map(fn (SalesOrderLine $l) => [
            'sales_order_line_id' => $l->id, 'item_id' => $l->item_id, 'qty' => $l->remainingToDeliver(), 'serials' => [],
        ])->values()->all() : [];
    }

    public static function form(Schema $schema): Schema
    {
        $line = fn (Get $get) => $get('sales_order_line_id') ? SalesOrderLine::with('item')->whereKey($get('sales_order_line_id'))->first() : null;

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('sales_order_id')->label('Pesanan')->required()->searchable()->live()->disabled(fn (?DeliveryOrder $record) => $record !== null)->dehydrated()
                ->options(fn () => SalesOrder::with('customer')->whereIn('status', ['confirmed', 'partial'])->orderByDesc('id')->get()->mapWithKeys(fn (SalesOrder $o) => [$o->id => "{$o->number} · {$o->customer->name}"])->all())
                ->default(fn () => request()->integer('order') ?: null)
                ->afterStateUpdated(fn (Set $set, ?string $state) => $set('lines', self::linesFor($state ? (int) $state : null))),
            Select::make('warehouse_id')->label('Gudang asal')->options(fn () => Warehouse::orderBy('name')->pluck('name', 'id')->all())->required()->default(fn () => Warehouse::default()?->id),
            DatePicker::make('delivery_date')->label('Tanggal kirim')->default(now())->required(),
            TextInput::make('carrier')->label('Ekspedisi / pengirim'),
            TextInput::make('vehicle_no')->label('No. kendaraan'),
            TextInput::make('driver')->label('Pengemudi'),
            TextInput::make('received_by')->label('Diterima oleh (nama penerima)')->helperText('Isi setelah barang sampai.'),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
            Repeater::make('lines')->relationship()->label('Barang dikirim')->columnSpanFull()->addable(false)->reorderable(false)->columns(['default' => 1, 'sm' => 3])
                ->default(fn () => self::linesFor(request()->integer('order') ?: null))->schema([
                    Select::make('sales_order_line_id')->label('Baris pesanan')->required()->columnSpan(['sm' => 2])->disabled()->dehydrated()
                        ->options(fn (Get $get) => SalesOrderLine::where('sales_order_id', $get('../../sales_order_id'))->pluck('description', 'id')->all()),
                    TextInput::make('qty')->label('Jumlah kirim')->numeric()->minValue(0.01)->required(),
                    Select::make('batch_id')->label('Batch (kosong = kedaluwarsa terdekat dulu)')->placeholder('Otomatis (FEFO)')
                        ->visible(fn (Get $get) => $line($get)?->item?->tracking === 'batch')
                        ->options(fn (Get $get) => StockBatch::where('item_id', $line($get)?->item_id)->orderBy('expiry_date')->get()->mapWithKeys(fn (StockBatch $b) => [$b->id => $b->batch_no.($b->expiry_date ? ' (exp '.$b->expiry_date->format('d M Y').')' : '')])->all()),
                    TagsInput::make('serials')->label('Nomor seri yang dikirim (satu per unit)')->columnSpanFull()
                        ->visible(fn (Get $get) => $line($get)?->item?->tracking === 'serial')->required(fn (Get $get) => $line($get)?->item?->tracking === 'serial'),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['order.customer', 'warehouse']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('number')->label('Nomor')->searchable(),
                TextColumn::make('order.number')->label('Pesanan')->searchable()->description(fn (DeliveryOrder $r) => $r->order->customer->name),
                TextColumn::make('delivery_date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('warehouse.name')->label('Gudang')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => $state === 'shipped' ? 'success' : 'gray')->formatStateUsing(fn ($state) => DeliveryOrder::STATUSES[$state] ?? $state),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(DeliveryOrder::STATUSES)])
            ->recordActions([ViewAction::make(), EditAction::make(), ...self::actions()]);
    }

    /** @return array<int|string, Action> */
    public static function actions(): array
    {
        return [
            Action::make('ship')->label('Kirim')->icon('heroicon-o-truck')->color('success')->requiresConfirmation()
                ->modalDescription('Stok keluar dari gudang, nomor seri tercatat terjual dengan garansi, dan pesanan diperbarui. Tidak bisa dibatalkan.')
                ->visible(fn (DeliveryOrder $r) => $r->status === 'draft' && auth()->user()->can('pengiriman.kelola'))
                ->action(function (DeliveryOrder $r) {
                    try {
                        $r->ship(auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title('Tidak bisa dikirim')->body($e->getMessage())->persistent()->send();

                        return;
                    }
                    Notification::make()->success()->title('Surat jalan terkirim, stok berkurang')->send();
                }),
            Action::make('invoice')->label('Buat faktur')->icon('heroicon-o-banknotes')->color('gray')
                ->visible(fn (DeliveryOrder $r) => $r->status === 'shipped' && auth()->user()->can('faktur.kelola'))
                ->action(function (DeliveryOrder $r) {
                    try {
                        $invoice = Invoice::fromDelivery($r, auth()->user());
                    } catch (DomainException $e) {
                        Notification::make()->danger()->title($e->getMessage())->send();

                        return null;
                    }

                    return redirect(InvoiceResource::getUrl('view', ['record' => $invoice]));
                }),
            Action::make('pdf')->label('Surat jalan PDF')->icon('heroicon-o-printer')->color('gray')
                ->url(fn (DeliveryOrder $r) => route('documents.pdf', ['type' => 'delivery', 'id' => $r->id]), shouldOpenInNewTab: true),
        ];
    }

    public static function getPages(): array
    {
        return ['index' => ListDeliveryOrders::route('/'), 'create' => CreateDeliveryOrder::route('/create'), 'view' => ViewDeliveryOrder::route('/{record}'), 'edit' => EditDeliveryOrder::route('/{record}/edit')];
    }
}
