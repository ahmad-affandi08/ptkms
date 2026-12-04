<?php

namespace App\Filament\Resources\ItemResource\RelationManagers;

use App\Domain\Inventory\Models\StockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class MovementsRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Riwayat stok';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['warehouse', 'batch', 'serial', 'user']))->defaultSort('id', 'desc')->columns([
            TextColumn::make('moved_at')->label('Waktu')->dateTime('d M Y H:i'),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => StockMovement::TYPES[$state] ?? $state),
            TextColumn::make('qty')->label('Jumlah')->alignEnd()->color(fn ($state) => $state < 0 ? 'danger' : 'success')->formatStateUsing(fn ($state) => ($state > 0 ? '+' : '').$state),
            TextColumn::make('warehouse.name')->label('Gudang'),
            TextColumn::make('batch.batch_no')->label('Batch')->placeholder('—'),
            TextColumn::make('serial.serial_no')->label('No. seri')->placeholder('—'),
            TextColumn::make('user.name')->label('Oleh')->placeholder('—'),
        ]);
    }
}
