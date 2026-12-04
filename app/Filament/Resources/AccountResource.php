<?php

namespace App\Filament\Resources;

use App\Domain\Accounting\Models\Account;
use App\Filament\Resources\AccountResource\Pages\ManageAccounts;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

class AccountResource extends Resource
{
    protected static ?string $model = Account::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedListBullet;

    protected static string|UnitEnum|null $navigationGroup = 'Akuntansi';

    protected static ?int $navigationSort = 6;

    protected static ?string $modelLabel = 'Akun';

    protected static ?string $pluralModelLabel = 'Bagan Akun';

    protected static ?string $navigationLabel = 'Bagan Akun';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canAny(['akuntansi.lihat', 'akuntansi.pengaturan']);
    }

    public static function canCreate(): bool
    {
        return auth()->user()->can('akuntansi.pengaturan');
    }

    public static function canEdit(Model $record): bool
    {
        return auth()->user()->can('akuntansi.pengaturan');
    }

    /** Akun yang sudah dipakai jurnal hanya bisa dinonaktifkan. */
    public static function canDelete(Model $record): bool
    {
        return auth()->user()->can('akuntansi.pengaturan') && $record instanceof Account && ! $record->lines()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('code')->label('Kode')->required()->maxLength(16)->regex('/^[0-9A-Za-z.\-]+$/')->unique(ignoreRecord: true),
            TextInput::make('name')->label('Nama akun')->required()->maxLength(160),
            Select::make('type')->label('Jenis')->options(Account::TYPES)->required()
                ->disabled(fn (?Account $record) => (bool) $record?->lines()->exists())->dehydrated()->helperText('Tidak bisa diubah setelah akun dipakai jurnal.'),
            Toggle::make('is_bank')->label('Akun kas/bank')->helperText('Bisa dipilih sebagai tempat uang masuk atau keluar.'),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('code')->paginated(false)->columns([
            TextColumn::make('code')->label('Kode')->searchable(),
            TextColumn::make('name')->label('Akun')->searchable(),
            TextColumn::make('type')->label('Jenis')->badge()->formatStateUsing(fn ($state) => Account::TYPES[$state] ?? $state),
            IconColumn::make('is_bank')->label('Kas/bank')->boolean(),
            IconColumn::make('is_active')->label('Aktif')->boolean(),
        ])->filters([SelectFilter::make('type')->label('Jenis')->options(Account::TYPES)])->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageAccounts::route('/')];
    }
}
