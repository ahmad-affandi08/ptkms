<?php

namespace App\Filament\Resources\ItemResource\RelationManagers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockSerial;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class SerialsRelationManager extends RelationManager
{
    protected static string $relationship = 'serials';

    protected static ?string $title = 'Nomor seri';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Item && $ownerRecord->tracking === 'serial';
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->modifyQueryUsing(fn ($query) => $query->with(['customer', 'warehouse']))->defaultSort('id', 'desc')->columns([
            TextColumn::make('serial_no')->label('Nomor seri')->searchable(),
            TextColumn::make('status')->label('Status')->badge()->formatStateUsing(fn ($state) => StockSerial::STATUSES[$state] ?? $state),
            TextColumn::make('warehouse.name')->label('Gudang')->placeholder('—'),
            TextColumn::make('customer.name')->label('Pelanggan')->placeholder('—'),
            TextColumn::make('delivered_on')->label('Dikirim')->date('d M Y')->placeholder('—'),
            TextColumn::make('warranty_until')->label('Garansi s/d')->date('d M Y')->placeholder('—')->color(fn (StockSerial $r) => $r->warranty_until?->lt(today()) ? 'danger' : null),
        ])->filters([SelectFilter::make('status')->options(StockSerial::STATUSES)->label('Status')]);
    }
}
