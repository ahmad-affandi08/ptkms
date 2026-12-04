<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Filament\Resources\AttendanceResource\Pages\ListAttendances;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AttendanceResource extends Resource
{
    protected static ?string $model = Attendance::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Absensi';

    protected static ?string $pluralModelLabel = 'Riwayat Absensi';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->employee || $user->canAny(['absensi.kelola', 'absensi.lihat-tim']));
    }

    // Catatan kehadiran tidak diubah atau dihapus dari sini; perbaikan lewat Koreksi Absen supaya ada alasan dan persetujuan.
    public static function canCreate(): bool
    {
        return false;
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

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('date', 'desc')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('D, d M Y')->sortable(),
                TextColumn::make('employee.full_name')->label('Karyawan')->searchable()->visible(fn () => auth()->user()->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim') !== []),
                TextColumn::make('clock_in_at')->label('Masuk')->formatStateUsing(fn (Attendance $r) => $r->localIn()?->format('H:i') ?? '—')->description(fn (Attendance $r) => $r->late_minutes ? "terlambat {$r->late_minutes} mnt" : null),
                TextColumn::make('clock_out_at')->label('Pulang')->formatStateUsing(fn (Attendance $r) => $r->localOut()?->format('H:i') ?? '—')->description(fn (Attendance $r) => $r->early_leave_minutes ? "lebih cepat {$r->early_leave_minutes} mnt" : ($r->clock_in_at && ! $r->clock_out_at && $r->date->lt(today()) ? 'lupa absen pulang' : null)),
                TextColumn::make('work_minutes')->label('Jam kerja')->formatStateUsing(fn ($state) => $state ? intdiv($state, 60).'j '.($state % 60).'m' : '—'),
                TextColumn::make('mode')->label('Tipe')->badge()->formatStateUsing(fn ($state) => $state === 'field' ? 'Lapangan' : 'Kantor'),
                TextColumn::make('source')->label('Sumber')->formatStateUsing(fn ($state) => Attendance::SOURCES[$state] ?? $state)->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                Filter::make('period')->label('Periode')->schema([DatePicker::make('from')->label('Dari'), DatePicker::make('until')->label('Sampai')])
                    ->query(fn (Builder $query, array $data) => $query->when($data['from'] ?? null, fn ($q, $d) => $q->whereDate('date', '>=', $d))->when($data['until'] ?? null, fn ($q, $d) => $q->whereDate('date', '<=', $d))),
                SelectFilter::make('employee_id')->label('Karyawan')->searchable()->options(fn () => Employee::whereIn('id', auth()->user()->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim') ?? Employee::pluck('id'))->orderBy('full_name')->pluck('full_name', 'id')->all()),
                Filter::make('no_checkout')->label('Belum absen pulang')->toggle()->query(fn (Builder $query) => $query->whereNotNull('clock_in_at')->whereNull('clock_out_at')),
                TernaryFilter::make('late')->label('Terlambat')->queries(true: fn (Builder $query) => $query->where('late_minutes', '>', 0), false: fn (Builder $query) => $query->where('late_minutes', 0), blank: fn (Builder $query) => $query),
            ])
            ->recordActions([
                Action::make('detail')->label('Detail')->icon('heroicon-o-map-pin')->modalSubmitAction(false)->modalCancelActionLabel('Tutup')
                    ->modalHeading(fn (Attendance $record) => $record->employee->full_name.' · '.$record->date->translatedFormat('d M Y'))
                    ->modalContent(fn (Attendance $record) => view('filament.hr.attendance-detail', ['record' => $record])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListAttendances::route('/')];
    }
}
