<?php

namespace App\Filament\Resources;

use App\Domain\Inventory\Models\Warehouse;
use App\Filament\Resources\WarehouseResource\Pages\ManageWarehouses;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class WarehouseResource extends Resource
{
    protected static ?string $model = Warehouse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static string|UnitEnum|null $navigationGroup = 'Stok & Pengiriman';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'Gudang';

    protected static ?string $pluralModelLabel = 'Gudang';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('stok.kelola');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama gudang')->required()->maxLength(100),
            TextInput::make('code')->label('Kode')->required()->maxLength(16)->unique(ignoreRecord: true),
            TextInput::make('address')->label('Alamat')->columnSpanFull(),
            Toggle::make('is_default')->label('Gudang bawaan'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('code')->label('Kode'),
            TextColumn::make('name')->label('Gudang')->description(fn (Warehouse $r) => $r->address),
            IconColumn::make('is_default')->label('Bawaan')->boolean(),
        ])->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWarehouses::route('/')];
    }
}
