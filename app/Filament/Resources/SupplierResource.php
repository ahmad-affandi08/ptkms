<?php

namespace App\Filament\Resources;

use App\Domain\Purchasing\Models\Supplier;
use App\Filament\Resources\SupplierResource\Pages\ManageSuppliers;
use App\Models\User;
use App\Support\Money;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class SupplierResource extends Resource
{
    protected static ?string $model = Supplier::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|UnitEnum|null $navigationGroup = 'Pembelian';

    protected static ?int $navigationSort = 1;

    protected static ?string $modelLabel = 'Pemasok';

    protected static ?string $pluralModelLabel = 'Pemasok';

    protected static ?string $recordTitleAttribute = 'name';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['pembelian.lihat', 'pemasok.kelola', 'pembelian.kelola', 'hutang.kelola']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('pemasok.kelola');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('pemasok.kelola');
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(['default' => 1, 'sm' => 2])->components([
            TextInput::make('name')->label('Nama pemasok')->required()->maxLength(200)->columnSpanFull()
                ->rule(fn (Get $get, ?Supplier $record) => fn (string $attribute, mixed $value, \Closure $fail) => Supplier::nameTaken((string) $value, $record?->id) && $fail('Pemasok dengan nama ini sudah terdaftar.')),
            TextInput::make('npwp')->label('NPWP')->maxLength(40),
            TextInput::make('payment_terms_days')->label('Termin pembayaran (hari)')->numeric()->minValue(0)->maxValue(365)->default(30)->required(),
            TextInput::make('contact_person')->label('Kontak'),
            TextInput::make('phone')->label('Telepon')->tel(),
            TextInput::make('email')->label('Email')->email(),
            TextInput::make('city')->label('Kota'),
            Textarea::make('address')->label('Alamat')->rows(2)->columnSpanFull(),
            TextInput::make('bank_name')->label('Bank'),
            TextInput::make('bank_account')->label('No. rekening')->helperText('Disimpan terenkripsi.'),
            TextInput::make('bank_holder')->label('Atas nama')->columnSpanFull(),
            Toggle::make('is_active')->label('Aktif')->default(true),
            Textarea::make('notes')->label('Catatan')->rows(2)->columnSpanFull(),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('name')->columns([
            TextColumn::make('code')->label('Kode')->searchable(),
            TextColumn::make('name')->label('Pemasok')->searchable()->description(fn (Supplier $r) => collect([$r->contact_person, $r->phone])->filter()->implode(' · ')),
            TextColumn::make('payment_terms_days')->label('Termin')->suffix(' hari'),
            TextColumn::make('outstanding')->label('Utang')->state(fn (Supplier $r) => $r->outstanding())->formatStateUsing(fn ($state) => $state > 0 ? Money::rp($state) : '—')->alignEnd()
                ->visible(fn () => auth()->user()->canAny(['hutang.kelola', 'hutang.setujui'])),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->filters([TernaryFilter::make('is_active')->label('Aktif')->default(true)])->recordActions([EditAction::make()->visible(fn () => auth()->user()->can('pemasok.kelola'))]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageSuppliers::route('/')];
    }
}
