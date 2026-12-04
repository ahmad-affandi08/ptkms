<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\HrSettings;
use App\Filament\Resources\AttendanceCorrectionResource\Pages\CreateAttendanceCorrection;
use App\Filament\Resources\AttendanceCorrectionResource\Pages\ListAttendanceCorrections;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;
use UnitEnum;

class AttendanceCorrectionResource extends Resource
{
    protected static ?string $model = AttendanceCorrection::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 5;

    protected static ?string $modelLabel = 'Koreksi Absen';

    protected static ?string $pluralModelLabel = 'Koreksi Absen';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->employee || $user->canAny(['absensi.kelola', 'absensi.lihat-tim']));
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getEloquentQuery(): Builder
    {
        $ids = auth()->user()->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $query) => $query->whereIn('employee_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('status', 'pending')->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        $window = (int) HrSettings::get('correction_window_days');

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('employee_id')->label('Karyawan')->visible(fn () => auth()->user()->can('absensi.kelola'))->required(fn () => auth()->user()->can('absensi.kelola') && ! auth()->user()->employee)
                ->searchable()->options(fn () => Employee::active()->orderBy('full_name')->pluck('full_name', 'id')->all())->default(fn () => auth()->user()->employee?->id)
                ->helperText('SDM bisa mengajukan atas nama karyawan.')->columnSpanFull(),
            DatePicker::make('date')->label('Tanggal')->required()->maxDate(now())
                ->minDate(fn () => auth()->user()->can('absensi.kelola') ? null : now()->subDays($window))->helperText("Koreksi paling lama $window hari setelah kejadian."),
            TextInput::make('reason')->label('Alasan')->required()->maxLength(200)->placeholder('Mis. lupa absen pulang, HP mati'),
            TimePicker::make('clock_in')->label('Jam masuk seharusnya')->seconds(false)->requiredWithout('clock_out'),
            TimePicker::make('clock_out')->label('Jam pulang seharusnya')->seconds(false)->requiredWithout('clock_in')->after('clock_in'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('d M Y')->sortable(),
                TextColumn::make('employee.full_name')->label('Karyawan')->searchable(),
                TextColumn::make('clock_in')->label('Masuk')->formatStateUsing(fn ($state) => $state ? substr($state, 0, 5) : '—'),
                TextColumn::make('clock_out')->label('Pulang')->formatStateUsing(fn ($state) => $state ? substr($state, 0, 5) : '—'),
                TextColumn::make('reason')->label('Alasan')->wrap(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', 'pending' => 'warning', default => 'gray'
                })
                    ->formatStateUsing(fn ($state) => AttendanceCorrection::STATUSES[$state] ?? $state)->description(fn (AttendanceCorrection $r) => $r->decision_note),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(AttendanceCorrection::STATUSES)->default('pending')])
            ->recordActions([
                Action::make('approve')->label('Setujui')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                    ->visible(fn (AttendanceCorrection $record) => $record->canDecideBy(auth()->user()))
                    ->action(function (AttendanceCorrection $record) {
                        $record->approve(auth()->user());
                        Notification::make()->success()->title('Koreksi disetujui, absensi diperbarui')->send();
                    }),
                Action::make('reject')->label('Tolak')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (AttendanceCorrection $record) => $record->canDecideBy(auth()->user()))
                    ->schema([TextInput::make('note')->label('Alasan penolakan')->required()])
                    ->action(fn (AttendanceCorrection $record, array $data) => $record->reject(auth()->user(), $data['note'])),
                Action::make('cancel')->label('Batalkan')->color('gray')->requiresConfirmation()
                    ->visible(fn (AttendanceCorrection $record) => $record->status === 'pending' && $record->employee->is(auth()->user()->employee))
                    ->action(function (AttendanceCorrection $record) {
                        $record->status === 'pending' || throw new LogicException('Hanya yang menunggu yang bisa dibatalkan.');
                        $record->update(['status' => 'cancelled']);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendanceCorrections::route('/'), 'create' => CreateAttendanceCorrection::route('/create')];
    }
}
