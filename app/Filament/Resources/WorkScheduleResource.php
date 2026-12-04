<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkSchedule;
use App\Filament\Resources\WorkScheduleResource\Pages\ManageWorkSchedules;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class WorkScheduleResource extends Resource
{
    protected static ?string $model = WorkSchedule::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Jadwal Kerja';

    protected static ?string $pluralModelLabel = 'Jadwal Kerja';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama jadwal')->required()->maxLength(100)->columnSpanFull(),
            CheckboxList::make('work_days')->label('Hari kerja')->options(WorkSchedule::DAYS)->columns(4)->required()->columnSpanFull()
                ->helperText('Batas hukum: 40 jam seminggu (UU 13/2003 Pasal 77). Contoh: 5 hari x 8 jam kerja, atau 6 hari x 7 jam.'),
            TimePicker::make('start_time')->label('Jam masuk')->seconds(false)->required()->default('08:00'),
            TimePicker::make('end_time')->label('Jam pulang')->seconds(false)->required()->default('17:00')->after('start_time'),
            TextInput::make('break_minutes')->label('Istirahat (menit)')->numeric()->minValue(0)->maxValue(240)->default(60)->required()->helperText('Dikurangkan dari jam kerja; paling sedikit 30 menit setelah 4 jam kerja berturut-turut.'),
            TextInput::make('late_tolerance_minutes')->label('Toleransi terlambat (menit)')->numeric()->minValue(0)->maxValue(120)->default(0)->required(),
            Toggle::make('is_default')->label('Jadwal bawaan karyawan baru')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Jadwal')->searchable(),
                TextColumn::make('work_days')->label('Hari')->formatStateUsing(fn ($state) => collect((array) $state)->map(fn ($d) => substr(WorkSchedule::DAYS[(int) $d] ?? '', 0, 3))->implode(', ')),
                TextColumn::make('start_time')->label('Jam')->formatStateUsing(fn ($state, WorkSchedule $r) => substr($r->start_time, 0, 5).' – '.substr($r->end_time, 0, 5)),
                TextColumn::make('weekly')->label('Jam/minggu')->state(fn (WorkSchedule $r) => round(count($r->work_days ?? []) * $r->dailyMinutes() / 60, 1)),
                IconColumn::make('is_default')->label('Bawaan')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (WorkSchedule $record) => ! Employee::where('work_schedule_id', $record->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageWorkSchedules::route('/')];
    }
}
