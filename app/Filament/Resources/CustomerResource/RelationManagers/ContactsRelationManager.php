<?php

namespace App\Filament\Resources\CustomerResource\RelationManagers;

use App\Filament\Resources\CustomerResource;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContactsRelationManager extends RelationManager
{
    protected static string $relationship = 'contacts';

    protected static ?string $title = 'Kontak';

    public function isReadOnly(): bool
    {
        return ! CustomerResource::canEdit($this->getOwnerRecord());
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return true;
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama')->required(),
            TextInput::make('position')->label('Jabatan'),
            TextInput::make('phone')->label('Telepon / WhatsApp')->tel(),
            TextInput::make('email')->label('Email')->email(),
            Toggle::make('is_primary')->label('Kontak utama'),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('name')->label('Nama')->description(fn ($r) => $r->position),
            TextColumn::make('phone')->label('Telepon')->placeholder('—'),
            TextColumn::make('email')->label('Email')->placeholder('—'),
            IconColumn::make('is_primary')->label('Utama')->boolean(),
        ])->headerActions([CreateAction::make()])->recordActions([EditAction::make(), DeleteAction::make()])->paginated(false);
    }
}
