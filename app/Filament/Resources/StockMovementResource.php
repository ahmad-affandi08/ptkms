<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Filament\Resources\StockMovementResource\Pages\ListStockMovements;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/** Buku besar stok, hanya dibaca. */
class StockMovementResource extends Resource
{
    protected static ?string $model = StockMovement::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQueueList;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Pergerakan Stok';

    protected static ?string $pluralModelLabel = 'Pergerakan Stok';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['stok.lihat', 'stok.kelola']);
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

    public static function table(Table $table): Table
    {
        return $table->defaultSort('id', 'desc')->modifyQueryUsing(fn ($query) => $query->with(['item', 'warehouse', 'batch', 'serial', 'user', 'source']))->columns([
            TextColumn::make('moved_at')->label('Waktu')->dateTime('d M Y H:i')->sortable(),
            TextColumn::make('item.name')->label('Barang')->searchable(),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state),
            TextColumn::make('qty')->label('Jumlah')->alignEnd()->color(fn ($state) => $state < 0 ? 'danger' : 'success')->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').$state),
            TextColumn::make('warehouse.name')->label('Gudang'),
            TextColumn::make('source.number')->label('Dokumen')->placeholder('—'),
            TextColumn::make('batch.batch_no')->label('Batch')->placeholder('—')->toggleable(),
            TextColumn::make('serial.serial_no')->label('No. seri')->placeholder('—')->toggleable(),
            TextColumn::make('user.name')->label('Oleh')->placeholder('—')->toggleable(),
        ])->filters([
            SelectFilter::make('item_id')->label('Barang')->searchable()->options(fn () => Item::orderBy('name')->pluck('name', 'id')->all()),
            SelectFilter::make('warehouse_id')->label('Gudang')->options(fn () => Warehouse::orderBy('name')->pluck('name', 'id')->all()),
            SelectFilter::make('type')->label('Jenis')->options(StockMovement::TYPES),
        ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListStockMovements::route('/')];
    }
}
