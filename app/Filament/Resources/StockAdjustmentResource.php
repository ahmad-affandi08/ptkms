<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Filament\Resources\StockAdjustmentResource\Pages\CreateStockAdjustment;
use App\Filament\Resources\StockAdjustmentResource\Pages\EditStockAdjustment;
use App\Filament\Resources\StockAdjustmentResource\Pages\ListStockAdjustments;
use App\Models\User;
use BackedEnum;
use DomainException;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class StockAdjustmentResource extends Resource
{
    protected static ?string $model = StockAdjustment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsVertical;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Penyesuaian Stok';

    protected static ?string $pluralModelLabel = 'Penyesuaian Stok (Opname)';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('stok.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return $record->getAttribute('status') === 'draft';
    }

    public static function canDelete(Model $record): bool
    {
        return $record->getAttribute('status') === 'draft';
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
            DatePicker::make('adjusted_on')->label('Tanggal')->default(now())->required(),
            TextInput::make('reason')->label('Alasan')->required()->maxLength(200)->placeholder('Mis. Opname akhir tahun, barang rusak')->columnSpanFull(),
            Repeater::make('lines')->relationship()->label('Selisih stok')->columnSpanFull()->defaultItems(1)->addActionLabel('Tambah barang')->columns(['default' => 1, 'sm' => 3])->schema([
                Select::make('item_id')->label('Barang')->required()->searchable()->live()
                    ->options(fn () => Item::where('kind', '!=', 'service')->where('tracking', '!=', 'serial')->orderBy('name')->pluck('name', 'id')->all())
                    ->helperText('Barang bernomor seri berubah lewat penerimaan barang.'),
                Select::make('batch_id')->label('Batch')->visible(fn (Get $get) => $item($get)?->tracking === 'batch')->required(fn (Get $get) => $item($get)?->tracking === 'batch')
                    ->options(fn (Get $get) => StockBatch::where('item_id', $get('item_id'))->pluck('batch_no', 'id')->all()),
                TextInput::make('qty_diff')->label('Selisih (+ lebih / - kurang)')->numeric()->required()->helperText('Mis. -3 bila fisik kurang 3 dari catatan.'),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with('warehouse'))->columns([
            TextColumn::make('number')->label('Nomor')->searchable(),
            TextColumn::make('adjusted_on')->label('Tanggal')->date('d M Y'),
            TextColumn::make('warehouse.name')->label('Gudang'),
            TextColumn::make('reason')->label('Alasan')->wrap(),
            TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => $state === 'posted' ? 'success' : 'gray')->formatStateUsing(fn ($state) => $state === 'posted' ? 'Diposting' : 'Draf'),
        ])->recordActions([self::postAction(), EditAction::make()]);
    }

    public static function postAction(): Action
    {
        return Action::make('post')->label('Posting')->icon('heroicon-o-check-circle')->color('success')->requiresConfirmation()
            ->visible(fn (StockAdjustment $record) => $record->status === 'draft')
            ->action(function (StockAdjustment $record) {
                try {
                    $record->post(auth()->user());
                } catch (DomainException $e) {
                    Notification::make()->danger()->title('Tidak bisa diposting')->body($e->getMessage())->persistent()->send();

                    return;
                }
                Notification::make()->success()->title('Stok disesuaikan')->send();
            });
    }

    public static function getPages(): array
    {
        return ['index' => ListStockAdjustments::route('/'), 'create' => CreateStockAdjustment::route('/create'), 'edit' => EditStockAdjustment::route('/{record}/edit')];
    }
}
