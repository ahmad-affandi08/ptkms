<?php

namespace App\Filament\Resources;

use App\Domain\Sales\Models\Opportunity;
use App\Filament\Resources\OpportunityResource\Pages\ManageOpportunities;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class OpportunityResource extends Resource
{
    protected static ?string $model = Opportunity::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedFunnel;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 2;

    protected static ?string $modelLabel = 'Prospek';

    protected static ?string $pluralModelLabel = 'Prospek & Pipeline';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pelanggan.kelola', 'penjualan.kelola', 'penjualan.lihat-semua', 'penjualan.lihat-tim']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('penjualan.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user->can('penjualan.kelola') && ($user->ownerIdsFor('penjualan.lihat-semua') === null || $record->getAttribute('owner_id') === $user->id);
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

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereIn('owner_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            Select::make('customer_id')->label('Pelanggan')->required()->searchable()->preload()
                ->options(fn () => CustomerResource::getEloquentQuery()->orderBy('name')->pluck('name', 'id')->all())
                ->helperText('Belum terdaftar? Tambahkan dulu di menu Pelanggan (status Prospek).')->columnSpanFull(),
            TextInput::make('title')->label('Judul / kebutuhan')->required()->maxLength(160)->placeholder('Mis. Pengadaan 2 unit USG 4D')->columnSpanFull(),
            TextInput::make('amount')->label('Perkiraan nilai (Rp)')->numeric()->minValue(0)->default(0),
            DatePicker::make('expected_close')->label('Perkiraan closing'),
            Select::make('stage')->label('Tahap')->options(Opportunity::STAGES)->required()->default('lead')->live(),
            Select::make('source')->label('Sumber')->options(Opportunity::SOURCES),
            TextInput::make('lost_reason')->label('Alasan kalah')->visible(fn (Get $get) => $get('stage') === 'lost')->required(fn (Get $get) => $get('stage') === 'lost')->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['customer', 'owner']))
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label('Prospek')->searchable()->description(fn (Opportunity $r) => $r->customer->name),
                TextColumn::make('stage')->label('Tahap')->badge()->color(fn ($state) => match ($state) {
                    'won' => 'success', 'lost' => 'danger', 'negotiation' => 'warning', default => 'gray'
                })->formatStateUsing(fn ($state) => Opportunity::STAGES[$state] ?? $state),
                TextColumn::make('amount')->label('Nilai')->formatStateUsing(fn ($state) => Money::rp($state))->alignEnd()->sortable(),
                TextColumn::make('expected_close')->label('Closing')->date('d M Y')->placeholder('—')->sortable()->color(fn (Opportunity $r) => $r->isOpen() && $r->expected_close?->lt(today()) ? 'danger' : null),
                TextColumn::make('owner.name')->label('Sales')->placeholder('—')->toggleable(),
            ])
            ->filters([
                SelectFilter::make('stage')->label('Tahap')->options(Opportunity::STAGES),
                SelectFilter::make('open')->label('Status')->options(['open' => 'Masih berjalan', 'closed' => 'Selesai (menang/kalah)'])->default('open')
                    ->query(fn (Builder $q, array $data) => match ($data['value'] ?? null) {
                        'open' => $q->whereNotIn('stage', ['won', 'lost']), 'closed' => $q->whereIn('stage', ['won', 'lost']), default => $q
                    }),
            ])
            ->recordActions([
                Action::make('quote')->label('Buat penawaran')->icon('heroicon-o-document-text')->color('gray')
                    ->visible(fn (Opportunity $r) => $r->isOpen() && auth()->user()->can('penjualan.kelola'))
                    ->url(fn (Opportunity $r) => QuotationResource::getUrl('create', ['customer_id' => $r->customer_id, 'opportunity_id' => $r->id])),
                Action::make('stage')->label('Pindah tahap')->icon('heroicon-o-arrow-right')->color('gray')
                    ->visible(fn (Opportunity $r) => $r->isOpen() && self::canEdit($r))
                    ->schema([
                        Select::make('stage')->label('Tahap baru')->options(fn (Opportunity $r) => collect(Opportunity::STAGES)->except($r->stage)->all())->required()->live(),
                        TextInput::make('lost_reason')->label('Alasan kalah')->visible(fn (Get $get) => $get('stage') === 'lost')->required(fn (Get $get) => $get('stage') === 'lost'),
                    ])
                    ->action(function (Opportunity $r, array $data) {
                        $r->moveTo($data['stage'], $data['lost_reason'] ?? null);
                        Notification::make()->success()->title('Tahap diperbarui')->send();
                    }),
                EditAction::make()->visible(fn (Opportunity $r) => self::canEdit($r)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageOpportunities::route('/')];
    }
}
