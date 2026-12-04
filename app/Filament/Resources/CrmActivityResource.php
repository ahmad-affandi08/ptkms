<?php

namespace App\Filament\Resources;

use App\Domain\Sales\Models\CrmActivity;
use App\Filament\Resources\CrmActivityResource\Pages\ManageCrmActivities;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CrmActivityResource extends Resource
{
    protected static ?string $model = CrmActivity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPhone;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 3;

    protected static ?string $modelLabel = 'Aktivitas';

    protected static ?string $pluralModelLabel = 'Aktivitas & Tindak Lanjut';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pelanggan.kelola', 'penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('pelanggan.kelola');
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
        $ids = auth()->user()->ownerIdsFor('penjualan.lihat-semua');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereIn('user_id', $ids));
    }

    public static function getNavigationBadge(): ?string
    {
        $count = static::getEloquentQuery()->where('follow_up_done', false)->whereDate('next_follow_up', '<=', today())->count();

        return $count ? (string) $count : null;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            Select::make('customer_id')->label('Pelanggan')->required()->searchable()->preload()->options(fn () => CustomerResource::getEloquentQuery()->orderBy('name')->pluck('name', 'id')->all())->columnSpanFull(),
            Select::make('type')->label('Jenis')->options(CrmActivity::TYPES)->required()->default('call'),
            DateTimePicker::make('happened_at')->label('Waktu')->default(now())->seconds(false)->required(),
            TextInput::make('summary')->label('Ringkasan')->required()->maxLength(255)->columnSpanFull(),
            DatePicker::make('next_follow_up')->label('Tindak lanjut berikutnya')->minDate(today()),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'user']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('happened_at')->label('Waktu')->dateTime('d M Y H:i')->sortable(),
                TextColumn::make('customer.name')->label('Pelanggan')->searchable(),
                TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => CrmActivity::TYPES[$state] ?? $state),
                TextColumn::make('summary')->label('Ringkasan')->wrap(),
                TextColumn::make('next_follow_up')->label('Tindak lanjut')->date('d M Y')->placeholder('—')
                    ->color(fn (CrmActivity $r) => ! $r->follow_up_done && $r->next_follow_up?->lte(today()) ? 'danger' : null)->description(fn (CrmActivity $r) => $r->follow_up_done ? 'selesai' : null),
                TextColumn::make('user.name')->label('Oleh')->placeholder('—')->toggleable(),
            ])
            ->filters([Filter::make('due')->label('Perlu tindak lanjut')->toggle()->query(fn (Builder $query) => $query->where('follow_up_done', false)->whereDate('next_follow_up', '<=', today()->addDays(7)))])
            ->recordActions([
                Action::make('done')->label('Selesai')->icon('heroicon-o-check')->color('success')
                    ->visible(fn (CrmActivity $r) => $r->next_follow_up && ! $r->follow_up_done && ($r->user_id === auth()->id() || auth()->user()->can('penjualan.lihat-semua')))
                    ->action(fn (CrmActivity $r) => $r->update(['follow_up_done' => true])),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCrmActivities::route('/')];
    }
}
