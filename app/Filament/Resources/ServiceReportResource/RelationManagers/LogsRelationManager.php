<?php

namespace App\Filament\Resources\ServiceReportResource\RelationManagers;

use App\Domain\FieldService\Models\ServiceReport;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LogsRelationManager extends RelationManager
{
    protected static string $relationship = 'logs';

    protected static ?string $title = 'Riwayat status';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
            TextColumn::make('user.name')->label('Oleh')->placeholder('-'),
            TextColumn::make('to_status')->label('Status')->badge()->formatStateUsing(fn ($state) => ServiceReport::STATUSES[$state] ?? $state),
            TextColumn::make('note')->label('Catatan')->wrap(),
        ])->paginated(false);
    }
}
