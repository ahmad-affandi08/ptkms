<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Hr\Support\Workdays;
use App\Filament\Resources\OvertimeRequestResource\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequestResource\Pages\ListOvertimeRequests;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use UnitEnum;

class OvertimeRequestResource extends Resource
{
    protected static ?string $model = OvertimeRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMoon;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 8;

    protected static ?string $modelLabel = 'Lembur';

    protected static ?string $pluralModelLabel = 'Lembur';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->employee || $user->canAny(['lembur.kelola', 'lembur.setujui-tim']));
    }

    public static function canCreate(): bool
    {
        return (bool) auth()->user()->employee;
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
        $ids = auth()->user()->employeeIdsFor('lembur.kelola', 'lembur.setujui-tim');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $query) => $query->whereIn('employee_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $ids = $user->employeeIdsFor('lembur.kelola', 'lembur.setujui-tim');
        $count = OvertimeRequest::with('employee')->where('status', 'pending')->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids))->get()->filter(fn (OvertimeRequest $r) => $r->canDecideBy($user))->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            DatePicker::make('date')->label('Tanggal lembur')->required()->live()->default(now()),
            TextInput::make('reason')->label('Pekerjaan yang dilakukan')->required()->maxLength(255),
            TimePicker::make('start_time')->label('Mulai')->seconds(false)->required()->live(),
            TimePicker::make('end_time')->label('Selesai')->seconds(false)->required()->live(),
            Placeholder::make('preview')->label('Perhitungan')->columnSpanFull()->content(function (Get $get) {
                $employee = auth()->user()->employee;
                if (! $employee || ! $get('date') || ! $get('start_time') || ! $get('end_time')) {
                    return 'Isi tanggal dan jam.';
                }
                $date = Carbon::parse($get('date'));
                $hours = OvertimeRequest::hoursBetween($get('start_time'), $get('end_time'));
                $type = Workdays::dayType($employee->workSchedule(), $date);
                $weighted = Overtime::weighted($hours, $type, count($employee->workSchedule()->work_days ?? [1, 2, 3, 4, 5]));

                return "$hours jam · ".Overtime::DAY_TYPES[$type]." · setara $weighted jam upah"
                    .(($problem = OvertimeRequest::problem($employee, $date, $get('start_time'), $get('end_time'))) ? " — $problem" : '');
            }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('employee'))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('date')->label('Tanggal')->date('D, d M Y')->sortable(),
                TextColumn::make('employee.full_name')->label('Karyawan')->searchable(),
                TextColumn::make('start_time')->label('Jam')->formatStateUsing(fn ($state, OvertimeRequest $r) => substr($r->start_time, 0, 5).' – '.substr($r->end_time, 0, 5))->description(fn (OvertimeRequest $r) => $r->reason),
                TextColumn::make('hours')->label('Jam lembur')->numeric(2)->description(fn (OvertimeRequest $r) => Overtime::DAY_TYPES[$r->day_type].' · setara '.$r->weighted_hours.' jam'),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray', default => 'warning'
                })
                    ->formatStateUsing(fn ($state) => OvertimeRequest::STATUSES[$state] ?? $state)->description(fn (OvertimeRequest $r) => $r->decision_note),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(OvertimeRequest::STATUSES)])
            ->recordActions([
                Action::make('approve')->label('Setujui')->icon('heroicon-o-check')->color('success')->requiresConfirmation()
                    ->visible(fn (OvertimeRequest $record) => $record->canDecideBy(auth()->user()))
                    ->action(fn (OvertimeRequest $record) => $record->approve(auth()->user())),
                Action::make('reject')->label('Tolak')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (OvertimeRequest $record) => $record->canDecideBy(auth()->user()))
                    ->schema([TextInput::make('note')->label('Alasan penolakan')->required()])
                    ->action(fn (OvertimeRequest $record, array $data) => $record->reject(auth()->user(), $data['note'])),
                Action::make('cancel')->label('Batalkan')->color('gray')->requiresConfirmation()
                    ->visible(fn (OvertimeRequest $record) => $record->canCancelBy(auth()->user()))
                    ->action(fn (OvertimeRequest $record) => $record->cancel(auth()->user())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListOvertimeRequests::route('/'), 'create' => CreateOvertimeRequest::route('/create')];
    }
}
