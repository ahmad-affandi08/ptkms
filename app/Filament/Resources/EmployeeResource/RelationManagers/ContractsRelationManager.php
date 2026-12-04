<?php

namespace App\Filament\Resources\EmployeeResource\RelationManagers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeContract;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ContractsRelationManager extends RelationManager
{
    protected static string $relationship = 'contracts';

    protected static ?string $title = 'Riwayat kontrak';

    public function isReadOnly(): bool
    {
        return ! auth()->user()->can('karyawan.kelola');
    }

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return auth()->user()->canAny(['karyawan.lihat', 'karyawan.kelola']);
    }

    public function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('type')->label('Jenis')->options(Employee::EMPLOYMENT)->required()->live(),
            TextInput::make('number')->label('Nomor perjanjian'),
            DatePicker::make('start_date')->label('Mulai')->required(),
            DatePicker::make('end_date')->label('Berakhir')->after('start_date')
                ->required(fn ($get) => in_array($get('type'), ['pkwt', 'magang', 'probation'], true))
                ->helperText('Kosong untuk PKWTT. Percobaan paling lama 3 bulan; PKWT paling lama 5 tahun termasuk perpanjangan (PP 35/2021).'),
            TextInput::make('notes')->label('Catatan')->columnSpanFull(),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->description(function () {
                $pkwt = EmployeeContract::where('employee_id', $this->getOwnerRecord()->getKey())->where('type', 'pkwt')->get()->sum(fn (EmployeeContract $c) => $c->end_date ? $c->start_date->diffInDays($c->end_date) : 0);

                return $pkwt ? 'Total PKWT: '.round($pkwt / 365, 1).' tahun (batas 5 tahun termasuk perpanjangan). Uang kompensasi PKWT: 1 bulan upah per 12 bulan masa kerja.' : null;
            })
            ->columns([
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Employee::EMPLOYMENT[$state] ?? $state),
                TextColumn::make('number')->label('Nomor')->placeholder('—'),
                TextColumn::make('start_date')->label('Mulai')->date('d M Y'),
                TextColumn::make('end_date')->label('Berakhir')->date('d M Y')->placeholder('Tanpa batas'),
                TextColumn::make('notes')->label('Catatan')->wrap()->placeholder('—'),
            ])
            ->headerActions([CreateAction::make()])
            ->recordActions([EditAction::make(), DeleteAction::make()])
            ->paginated(false);
    }
}
