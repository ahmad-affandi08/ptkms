<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkLocation;
use App\Filament\Resources\WorkLocationResource\Pages\ManageWorkLocations;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class WorkLocationResource extends Resource
{
    protected static ?string $model = WorkLocation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMapPin;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Lokasi Kerja';

    protected static ?string $pluralModelLabel = 'Lokasi Kerja';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama lokasi')->required()->maxLength(100)->columnSpanFull(),
            TextInput::make('address')->label('Alamat')->maxLength(255)->columnSpanFull(),
            TextInput::make('latitude')->label('Lintang (latitude)')->numeric()->required()->minValue(-11.5)->maxValue(6.5)->helperText('Salin dari Google Maps: klik kanan titik lokasi, angka pertama.'),
            TextInput::make('longitude')->label('Bujur (longitude)')->numeric()->required()->minValue(94)->maxValue(142)->helperText('Angka kedua dari Google Maps.'),
            TextInput::make('radius_m')->label('Radius absen (meter)')->numeric()->required()->minValue(20)->maxValue(5000)->default(100)->suffix('m')->helperText('Karyawan tipe Kantor hanya bisa absen di dalam radius ini.'),
            Select::make('timezone')->label('Zona waktu')->options(WorkLocation::TIMEZONES)->required()->default('Asia/Jakarta'),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Lokasi')->searchable()->description(fn (WorkLocation $r) => $r->address),
                TextColumn::make('radius_m')->label('Radius')->suffix(' m'),
                TextColumn::make('timezone')->label('Zona')->formatStateUsing(fn ($state) => WorkLocation::TIMEZONES[$state] ?? $state),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (WorkLocation $record) => ! Employee::where('work_location_id', $record->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWorkLocations::route('/')];
    }
}
