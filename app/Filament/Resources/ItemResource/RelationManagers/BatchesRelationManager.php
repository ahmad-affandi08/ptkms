<?php

namespace App\Filament\Resources\ItemResource\RelationManagers;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class BatchesRelationManager extends RelationManager
{
    protected static string $relationship = 'batches';

    protected static ?string $title = 'Batch & kedaluwarsa';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return $ownerRecord instanceof Item && $ownerRecord->tracking === 'batch';
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('expiry_date')->columns([
            TextColumn::make('batch_no')->label('Batch')->searchable(),
            TextColumn::make('expiry_date')->label('Kedaluwarsa')->date('d M Y')->placeholder('—')->sortable()
                ->color(fn (StockBatch $r) => $r->expiry_date?->lt(today()) ? 'danger' : ($r->expiry_date?->lt(today()->addDays(90)) ? 'warning' : null)),
            TextColumn::make('on_hand')->label('Stok')->state(fn (StockBatch $r) => (float) $r->item->movements()->where('batch_id', $r->id)->sum('qty'))->alignEnd(),
        ]);
    }
}
