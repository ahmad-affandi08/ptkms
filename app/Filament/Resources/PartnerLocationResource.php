<?php

namespace App\Filament\Resources;

use App\Domain\FieldService\Models\PartnerLocation;
use App\Filament\Resources\PartnerLocationResource\Pages\ManagePartnerLocations;
use App\Models\User;
use App\Support\Provinces;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

class PartnerLocationResource extends Resource
{
    protected static ?string $model = PartnerLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Servis';

    protected static ?string $modelLabel = 'Mitra Rumah Sakit';

    protected static ?string $pluralModelLabel = 'Mitra Rumah Sakit (Peta)';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canManageService();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('province_code')->label('Provinsi')->options(Provinces::ALL)->searchable()->required(),
            TextInput::make('hospital_name')->label('Nama rumah sakit')->required()->maxLength(150)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule, Get $get) => $rule->where('province_code', $get('province_code'))),
            TextInput::make('address')->label('Alamat')->required()->maxLength(255)->columnSpanFull(),
            TextInput::make('maintenance_count')->label('Jumlah maintenance')->numeric()->minValue(0)->default(0)->required(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('province_name')
            ->columns([
                TextColumn::make('province_name')->label('Provinsi')->searchable()->sortable(),
                TextColumn::make('hospital_name')->label('Rumah sakit')->searchable()->description(fn (PartnerLocation $r) => $r->address),
                TextColumn::make('maintenance_count')->label('Maintenance')->numeric()->sortable()->alignEnd(),
            ])
            ->filters([SelectFilter::make('province_code')->label('Provinsi')->options(Provinces::ALL)])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePartnerLocations::route('/')];
    }
}
