<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Holiday;
use App\Filament\Resources\HolidayResource\Pages\ManageHolidays;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class HolidayResource extends Resource
{
    protected static ?string $model = Holiday::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCalendarDays;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 4;

    protected static ?string $modelLabel = 'Hari Libur';

    protected static ?string $pluralModelLabel = 'Hari Libur';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            DatePicker::make('date')->label('Tanggal')->required()->unique(ignoreRecord: true),
            TextInput::make('name')->label('Nama hari libur')->required()->maxLength(100),
            Select::make('type')->label('Jenis')->options(Holiday::TYPES)->required()->default('national'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('l, d M Y')->sortable(),
                TextColumn::make('name')->label('Hari libur')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Holiday::TYPES[$state] ?? $state),
            ])
            ->recordActions([
                Action::make('deduct')->label('Potong cuti')->icon('heroicon-o-scissors')->color('gray')->requiresConfirmation()
                    ->visible(fn (Holiday $record) => $record->type === 'collective' && auth()->user()->can('cuti.kelola'))
                    ->modalDescription('Memotong 1 hari cuti tahunan dari setiap karyawan aktif yang punya saldo, sebagaimana kebijakan cuti bersama perusahaan. Karyawan tanpa saldo dilewati. Aman diulang.')
                    ->action(function (Holiday $record) {
                        $result = $record->deductAnnualLeave();
                        Notification::make()->success()->title("{$result['applied']} karyawan dipotong, {$result['skipped']} dilewati (saldo kosong)")->send();
                    }),
                EditAction::make(),
                DeleteAction::make()->visible(fn (Holiday $record) => true),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageHolidays::route('/')];
    }
}
