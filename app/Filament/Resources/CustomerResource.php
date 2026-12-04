<?php

namespace App\Filament\Resources;

use App\Domain\Sales\Models\Customer;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\EditCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\CustomerResource\Pages\ViewCustomer;
use App\Filament\Resources\CustomerResource\RelationManagers\ActivitiesRelationManager;
use App\Filament\Resources\CustomerResource\RelationManagers\ContactsRelationManager;
use App\Models\User;
use App\Support\Money;
use App\Support\Provinces;
use BackedEnum;
use Closure;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class CustomerResource extends Resource
{
    protected static ?string $model = Customer::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice;

    protected static string|UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Pelanggan';

    protected static ?string $pluralModelLabel = 'Pelanggan';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pelanggan.kelola', 'pelanggan.lihat-semua', 'penjualan.lihat-semua', 'penjualan.lihat-tim']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('pelanggan.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        $user = auth()->user();

        return $user->can('pelanggan.kelola') && ($user->can('pelanggan.lihat-semua') || $record->getAttribute('owner_id') === $user->id);
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /** Sales hanya melihat pelanggan miliknya (dan bawahannya bila manajer); admin operasional melihat semuanya. */
    public static function getEloquentQuery(): Builder
    {
        $ids = auth()->user()->ownerIdsFor('pelanggan.lihat-semua');

        return parent::getEloquentQuery()->when($ids !== null, fn (Builder $q) => $q->whereIn('owner_id', $ids));
    }

    public static function form(Schema $schema): Schema
    {
        $canPickOwner = fn () => auth()->user()->can('pelanggan.lihat-semua');

        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama pelanggan')->required()->maxLength(160)->columnSpanFull()
                ->rule(fn (?Customer $record) => function (string $attribute, mixed $value, Closure $fail) use ($record) {
                    // Dicek ke semua sales supaya satu rumah sakit tidak didata dua kali; pemiliknya disebut agar bisa berkoordinasi.
                    if (Customer::nameTaken((string) $value, $record?->id)) {
                        $owner = Customer::where('name_key', Customer::key((string) $value))->with('owner')->first()?->owner?->name;
                        $fail('Pelanggan dengan nama serupa sudah terdaftar'.($owner ? " atas nama $owner" : '').'. Hubungi pemiliknya atau admin operasional.');
                    }
                }),
            Select::make('type')->label('Jenis')->options(Customer::TYPES)->required(),
            Select::make('status')->label('Status')->options(Customer::STATUSES)->required(),
            TextInput::make('address')->label('Alamat')->maxLength(255)->columnSpanFull(),
            TextInput::make('city')->label('Kota / kabupaten'),
            Select::make('province_code')->label('Provinsi')->options(Provinces::ALL)->searchable(),
            TextInput::make('phone')->label('Telepon')->tel(),
            TextInput::make('email')->label('Email')->email(),
            TextInput::make('npwp')->label('NPWP')->maxLength(24)->helperText('Untuk faktur pajak.'),
            TextInput::make('payment_terms_days')->label('Termin pembayaran (hari)')->numeric()->minValue(0)->maxValue(365)->default(30)->required(),
            TextInput::make('credit_limit')->label('Batas kredit (Rp)')->numeric()->minValue(0)->helperText('Kosong = tanpa batas. Pesanan yang melewatinya diblokir sampai Direktur menyetujui.')
                ->visible(fn () => auth()->user()->canAny(['penjualan.diskon-bebas', 'faktur.kelola', 'penjualan.pengaturan'])),
            Select::make('owner_id')->label('Sales penanggung jawab')->options(fn () => User::permission('penjualan.kelola')->where('is_active', true)->orderBy('name')->pluck('name', 'id')->all())
                ->default(fn () => auth()->id())->searchable()->visible($canPickOwner)->dehydratedWhenHidden(),
            Textarea::make('billing_address')->label('Alamat penagihan (bila berbeda)')->rows(2)->columnSpanFull(),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('owner'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('code')->label('Kode')->searchable()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('name')->label('Pelanggan')->searchable()->sortable()->description(fn (Customer $r) => collect([Customer::TYPES[$r->type] ?? null, $r->city])->filter()->implode(' · ')),
                TextColumn::make('owner.name')->label('Sales')->placeholder('—')->toggleable(),
                TextColumn::make('status')->label('Status')->badge()->color(fn ($state) => match ($state) {
                    'active' => 'success', 'inactive' => 'gray', default => 'warning'
                })->formatStateUsing(fn ($state) => Customer::STATUSES[$state] ?? $state),
                TextColumn::make('outstanding')->label('Piutang')->state(fn (Customer $r) => $r->outstanding())->formatStateUsing(fn ($state) => $state > 0 ? Money::rp($state) : '—')->alignEnd()
                    ->visible(fn () => auth()->user()->canAny(['faktur.kelola', 'penjualan.lihat-semua'])),
            ])
            ->filters([
                SelectFilter::make('status')->label('Status')->options(Customer::STATUSES),
                SelectFilter::make('type')->label('Jenis')->options(Customer::TYPES),
                SelectFilter::make('owner_id')->label('Sales')->options(fn () => User::permission('penjualan.kelola')->orderBy('name')->pluck('name', 'id')->all())->visible(fn () => auth()->user()->can('pelanggan.lihat-semua')),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()]);
    }

    public static function getRelations(): array
    {
        return [ContactsRelationManager::class, ActivitiesRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListCustomers::route('/'),
            'create' => CreateCustomer::route('/create'),
            'view' => ViewCustomer::route('/{record}'),
            'edit' => EditCustomer::route('/{record}/edit'),
        ];
    }
}
