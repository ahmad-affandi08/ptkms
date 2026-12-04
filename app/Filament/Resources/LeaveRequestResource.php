<?php

namespace App\Filament\Resources;

use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Support\LeaveLedger;
use App\Filament\Resources\LeaveRequestResource\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequestResource\Pages\ListLeaveRequests;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\SpatieMediaLibraryFileUpload;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;
use UnitEnum;

class LeaveRequestResource extends Resource
{
    protected static ?string $model = LeaveRequest::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSun;

    protected static string|UnitEnum|null $navigationGroup = 'SDM';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'Cuti & Izin';

    protected static ?string $pluralModelLabel = 'Cuti & Izin';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && ($user->employee || $user->canAny(['cuti.kelola', 'cuti.setujui-tim']));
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
        $ids = auth()->user()->employeeIdsFor('cuti.kelola', 'cuti.setujui-tim');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $query) => $query->whereIn('employee_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $user = auth()->user();
        $ids = $user->employeeIdsFor('cuti.kelola', 'cuti.setujui-tim');
        $count = LeaveRequest::with(['employee', 'type'])->whereIn('status', ['pending_manager', 'pending_hr'])->when($ids !== null, fn ($q) => $q->whereIn('employee_id', $ids))
            ->get()->filter(fn (LeaveRequest $r) => $r->canDecideBy($user))->count();

        return $count ? (string) $count : null;
    }

    private static function type(Get $get): ?LeaveType
    {
        $id = $get('leave_type_id');

        return $id ? LeaveType::whereKey($id)->first() : null;
    }

    /** Hitungan hari dan saldo yang tampil langsung di form supaya karyawan tahu sebelum mengajukan. */
    private static function preview(Get $get): ?Htmlable
    {
        $employee = auth()->user()->employee;
        $type = self::type($get);
        if (! $employee || ! $type || ! $get('start_date') || ! $get('end_date')) {
            return null;
        }

        $from = Carbon::parse($get('start_date'));
        $to = Carbon::parse($get('end_date'));
        $days = LeaveRequest::countDays($employee, $type, $from, $to, $get('half_day') ?: null);
        $problem = LeaveRequest::problem($employee, $type, $from, $to, $get('half_day') ?: null);
        $balance = $type->uses_balance ? ' · sisa saldo '.LeaveLedger::available($employee, $type, $from).' hari' : '';

        return new HtmlString(e("$days hari kerja$balance").($problem ? '<br><span style="color:#b83336">'.e($problem).'</span>' : ''));
    }

    public static function form(Schema $schema): Schema
    {
        $employee = auth()->user()->employee;

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('leave_type_id')->label('Jenis')->required()->live()->native(false)
                ->options(fn () => LeaveType::forGender($employee?->gender)->pluck('name', 'id')->all())
                ->helperText(fn (Get $get) => self::type($get)?->basis)->columnSpanFull(),
            DatePicker::make('start_date')->label('Mulai')->required()->live(),
            DatePicker::make('end_date')->label('Sampai')->required()->live()->afterOrEqual('start_date'),
            Select::make('half_day')->label('Setengah hari')->options(['am' => 'Pagi (kerja siang)', 'pm' => 'Siang (kerja pagi)'])->placeholder('Tidak')->live()
                ->visible(fn (Get $get) => $get('start_date') && $get('start_date') === $get('end_date') && ! self::type($get)?->counts_calendar_days),
            Placeholder::make('preview')->label('Perhitungan')->content(fn (Get $get) => self::preview($get) ?? 'Pilih jenis dan tanggal.')->columnSpanFull(),
            TextInput::make('reason')->label('Alasan / keterangan')->maxLength(255)->columnSpanFull(),
            TextInput::make('contact_phone')->label('No. yang bisa dihubungi saat cuti')->tel()->default($employee?->phone),
            SpatieMediaLibraryFileUpload::make('attachments')->label('Lampiran (surat dokter, undangan, dsb.)')->collection('attachments')->disk('local')->visibility('private')
                ->multiple()->maxFiles(3)->maxSize(5120)->downloadable()->openable()->columnSpanFull()
                ->required(function (Get $get) {
                    $type = self::type($get);
                    $employee = auth()->user()->employee;

                    return $type?->attachment_after_days !== null && $get('start_date') && $get('end_date') && $employee
                        && LeaveRequest::countDays($employee, $type, Carbon::parse($get('start_date')), Carbon::parse($get('end_date')), null) > $type->attachment_after_days;
                }),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['employee', 'type']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('employee.full_name')->label('Karyawan')->searchable(),
                TextColumn::make('type.name')->label('Jenis')->description(fn (LeaveRequest $r) => $r->reason),
                TextColumn::make('start_date')->label('Tanggal')->formatStateUsing(fn (LeaveRequest $r) => $r->period())->sortable(),
                TextColumn::make('days')->label('Hari')->numeric(1),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'approved' => 'success', 'rejected' => 'danger', 'cancelled' => 'gray', default => 'warning'
                })
                    ->formatStateUsing(fn ($state) => LeaveRequest::STATUSES[$state] ?? $state)
                    ->description(fn (LeaveRequest $r) => $r->hr_note ?: $r->manager_note),
            ])
            ->filters([SelectFilter::make('status')->label('Status')->options(LeaveRequest::STATUSES)])
            ->recordActions([
                Action::make('approve')->label('Setujui')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (LeaveRequest $record) => $record->canDecideBy(auth()->user()))
                    ->schema([TextInput::make('note')->label('Catatan (opsional)')])
                    ->action(fn (LeaveRequest $record, array $data) => $record->approve(auth()->user(), $data['note'] ?? null)),
                Action::make('reject')->label('Tolak')->icon('heroicon-o-x-mark')->color('danger')
                    ->visible(fn (LeaveRequest $record) => $record->canDecideBy(auth()->user()))
                    ->schema([TextInput::make('note')->label('Alasan penolakan')->required()])
                    ->action(fn (LeaveRequest $record, array $data) => $record->reject(auth()->user(), $data['note'])),
                Action::make('cancel')->label('Batalkan')->color('gray')->requiresConfirmation()
                    ->visible(fn (LeaveRequest $record) => $record->canCancelBy(auth()->user()))
                    ->action(fn (LeaveRequest $record) => $record->cancel(auth()->user())),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ListLeaveRequests::route('/'), 'create' => CreateLeaveRequest::route('/create')];
    }
}
