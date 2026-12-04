<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Filament\Resources\StockReceiptResource\Pages\CreateStockReceipt;
use App\Filament\Resources\StockReceiptResource\Pages\EditStockReceipt;
use App\Filament\Resources\StockReceiptResource\Pages\ListStockReceipts;
use App\Models\User;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Placeholder;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StockReceiptResource extends Resource
{
    protected static ?string $model = StockReceipt::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowDownTray;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Penerimaan Barang';

    protected static ?string $pluralModelLabel = 'Penerimaan Barang';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['stok.kelola', 'stok.lihat']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('stok.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('stok.kelola') && $record->getAttribute('status') === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()->can('stok.kelola') && $record->getAttribute('status') === 'draft';
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        $item = fn (Get $get) => $get('item_id') ? Item::whereKey($get('item_id'))->first() : null;

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('warehouse_id')->label('Gudang')->options(fn () => Warehouse::orderBy('name')->pluck('name', 'id')->all())->required()->default(fn () => Warehouse::default()?->id),
            DatePicker::make('received_on')->label('Tanggal terima')->default(now())->required(),
            Placeholder::make('po')->label('Pesanan pembelian')->content(fn (?StockReceipt $record) => $record?->purchase_order_id ? $record->purchaseOrder->number : '—')->visible(fn (?StockReceipt $record) => (bool) $record?->purchase_order_id),
            TextInput::make('supplier_name')->label('Pemasok'),
            TextInput::make('supplier_doc_no')->label('No. surat jalan / faktur pemasok'),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
            Repeater::make('lines')->relationship()->label('Barang diterima')->columnSpanFull()->defaultItems(1)->addActionLabel('Tambah barang')->columns(['default' => 1, 'sm' => 4])->schema([
                Hidden::make('purchase_order_line_id'),
                Select::make('item_id')->label('Barang')->required()->searchable()->live()->columnSpan(['sm' => 2])
                    ->options(fn () => Item::where('is_active', true)->where('kind', '!=', 'service')->orderBy('name')->pluck('name', 'id')->all())
                    ->afterStateUpdated(fn (Set $set, ?string $state) => $set('unit_cost', (float) Item::whereKey($state)->value('avg_cost'))),
                TextInput::make('qty')->label('Jumlah')->numeric()->minValue(0.01)->required()->default(1),
                TextInput::make('unit_cost')->label('Harga beli / unit (Rp)')->numeric()->minValue(0)->default(0),
                TextInput::make('batch_no')->label('No. batch')->visible(fn (Get $get) => $item($get)?->tracking === 'batch')->required(fn (Get $get) => $item($get)?->tracking === 'batch'),
                DatePicker::make('expiry_date')->label('Kedaluwarsa')->visible(fn (Get $get) => $item($get)?->tracking === 'batch')->required(fn (Get $get) => $item($get)?->tracking === 'batch')->minDate(today()),
                TagsInput::make('serials')->label('Nomor seri (satu per unit; Enter tiap nomor)')->columnSpanFull()
                    ->visible(fn (Get $get) => $item($get)?->tracking === 'serial')->required(fn (Get $get) => $item($get)?->tracking === 'serial'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['warehouse', 'purchaseOrder'])->withCount('lines'))->columns([
            TextColumn::make('number')->label('Nomor')->searchable(),
            TextColumn::make('received_on')->label('Tanggal')->date('d M Y')->sortable(),
            TextColumn::make('warehouse.name')->label('Gudang'),
            TextColumn::make('supplier_name')->label('Pemasok')->placeholder('—')->description(fn (StockReceipt $r) => collect([$r->purchaseOrder?->number, $r->supplier_doc_no])->filter()->implode(' · ')),
            TextColumn::make('lines_count')->label('Baris'),
            TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => $state === 'posted' ? 'success' : 'gray')->formatStateUsing(fn ($state) => StockReceipt::STATUSES[$state] ?? $state),
        ])->recordActions([self::postAction(), EditAction::make()]);
    }

    public static function postAction(): Action
    {
        return Action::make('post')->label('Posting')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
            ->modalDescription('Barang masuk ke stok dan dokumen terkunci. Salah input dikoreksi lewat Penyesuaian Stok.')
            ->visible(fn (StockReceipt $record) => $record->status === 'draft' && auth()->user()->can('stok.kelola'))
            ->action(function (StockReceipt $record) {
                try {
                    $record->post(auth()->user());
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('Tidak bisa diposting')->body($e->getMessage())->persistent()->send();

                    return;
                }
                Notification::make()->success()->title('Barang masuk ke stok')->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListStockReceipts::route('/'), 'create' => CreateStockReceipt::route('/create'), 'edit' => EditStockReceipt::route('/{record}/edit')];
    }
}
