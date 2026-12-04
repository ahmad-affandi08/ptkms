<?php

namespace App\Filament\Resources\FinanceVoucherResource\RelationManagers;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\FinanceVoucherLog;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class LogsRelationManager extends RelationManager
{
    protected static string $relationship = 'logs';

    protected static ?string $title = 'Riwayat';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('created_at')->label('Waktu')->dateTime('d M Y H:i'),
            TextColumn::make('user.name')->label('Oleh'),
            TextColumn::make('action')->label('Aksi')->badge()->formatStateUsing(fn ($state) => FinanceVoucherLog::ACTIONS[$state] ?? $state),
            TextColumn::make('to_status')->label('Status')->formatStateUsing(fn ($state) => FinanceVoucher::STATUSES[$state] ?? $state),
            TextColumn::make('note')->label('Catatan')->wrap()->placeholder('-'),
        ])->paginated(false);
    }
}
