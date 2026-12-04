<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Department;
use App\Filament\Resources\DepartmentResource\Pages\ManageDepartments;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class DepartmentResource extends Resource
{
    protected static ?string $model = Department::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Departemen';

    protected static ?string $pluralModelLabel = 'Departemen';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama departemen')->required()->maxLength(100)->unique(ignoreRecord: true),
            TextInput::make('code')->label('Kode')->maxLength(16),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Departemen')->searchable()->sortable(),
                TextColumn::make('code')->label('Kode'),
                TextColumn::make('employees_count')->label('Karyawan')->counts('employees'),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (Department $record) => ! $record->employees()->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageDepartments::route('/')];
    }
}
