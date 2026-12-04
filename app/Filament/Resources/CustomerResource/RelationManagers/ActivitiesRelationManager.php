<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Domain\Sales\Models\CrmActivity;
use Filament\Actions\CreateAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ActivitiesRelationManager extends RelationManager
{
    protected static string $relationship = 'activities';

    protected static ?string $title = 'Aktivitas & tindak lanjut';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function isReadOnly(): bool
    {
        return false;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label('Jenis')->options(CrmActivity::TYPES)->required()->default('call'),
            DateTimePicker::make('happened_at')->label('Waktu')->default(now())->seconds(false)->required(),
            TextInput::make('summary')->label('Ringkasan')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('next_follow_up')->label('Tindak lanjut berikutnya')->minDate(today())->helperText('Anda diingatkan pada tanggal ini.'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->defaultSort('happened_at', 'desc')->columns([
            TextColumn::make('happened_at')->label('Waktu')->dateTime('d M Y H:i'),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => CrmActivity::TYPES[$state] ?? $state),
            TextColumn::make('summary')->label('Ringkasan')->wrap(),
            TextColumn::make('user.name')->label('Oleh')->placeholder('—'),
            TextColumn::make('next_follow_up')->label('Tindak lanjut')->date('d M Y')->placeholder('—'),
        ])->headerActions([CreateAction::make()->mutateDataUsing(fn (array $data) => [...$data, 'user_id' => auth()->id()])]);
    }
}
