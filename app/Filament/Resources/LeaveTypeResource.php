<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\LeaveType;
use App\Filament\Resources\LeaveTypeResource\Pages\ManageLeaveTypes;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

class LeaveTypeResource extends Resource
{
    protected static ?string $model = LeaveType::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTag;

    protected static string|UnitEnum|null $navigationGroup = 'Pengaturan SDM';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Jenis Cuti';

    protected static ?string $pluralModelLabel = 'Jenis Cuti';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('sdm.pengaturan');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama')->required()->maxLength(80)->unique(ignoreRecord: true),
            TextInput::make('code')->label('Kode')->required()->maxLength(24)->unique(ignoreRecord: true)->disabled(fn (?LeaveType $record) => $record?->code === 'ANNUAL')->dehydrated(),
            Toggle::make('is_paid')->label('Upah tetap dibayar')->default(true),
            Toggle::make('uses_balance')->label('Memotong saldo cuti tahunan')->helperText('Hanya Cuti Tahunan yang punya saldo.'),
            TextInput::make('max_days')->label('Batas hari per pengajuan')->numeric()->minValue(0.5)->helperText('Kosong = tanpa batas.'),
            TextInput::make('attachment_after_days')->label('Lampiran wajib bila lebih dari (hari)')->numeric()->minValue(0)->helperText('Mis. surat dokter untuk sakit lebih dari 1 hari.'),
            Toggle::make('counts_calendar_days')->label('Dihitung hari kalender (termasuk akhir pekan)'),
            Select::make('gender')->label('Khusus')->options(['L' => 'Laki-laki', 'P' => 'Perempuan'])->placeholder('Semua'),
            Textarea::make('basis')->label('Dasar aturan / keterangan')->rows(2)->columnSpanFull(),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Jenis')->searchable()->description(fn (LeaveType $r) => $r->basis),
                IconColumn::make('is_paid')->label('Berbayar')->boolean(),
                TextColumn::make('max_days')->label('Hak/pengajuan')->placeholder('—')->suffix(' hari'),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make()->visible(fn (LeaveType $record) => $record->code !== 'ANNUAL' && ! $record->leaveRequestsExist()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageLeaveTypes::route('/')];
    }
}
