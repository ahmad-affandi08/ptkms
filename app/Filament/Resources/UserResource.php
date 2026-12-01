<?php

namespace App\Filament\Resources;

use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\FinanceVoucher;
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
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $modelLabel = 'Pengguna';

    protected static ?string $pluralModelLabel = 'Pengguna';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->canManageService();
    }

    /** Admin servis hanya mengelola akun teknisi; akun lain bukan wewenangnya. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery();

        return auth()->user()->isAdmin() ? $query : $query->where('role', User::ROLE_TECHNICIAN);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama')->required(),
            TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
            Select::make('role')->label('Peran')->required()
                ->default(fn () => auth()->user()->isAdmin() ? User::ROLE_EDITOR : User::ROLE_TECHNICIAN)
                ->options(fn () => auth()->user()->isAdmin() ? User::ROLES : [User::ROLE_TECHNICIAN => User::ROLES[User::ROLE_TECHNICIAN]]),
            TextInput::make('password')->password()->revealable()
                ->required(fn (string $operation) => $operation === 'create')
                ->dehydrated(fn (?string $state) => filled($state))
                ->rule('min:10')
                ->helperText('Kosongkan saat edit bila tidak diganti.'),
            Toggle::make('is_active')->label('Aktif')->default(true),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label('Nama')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('role')->label('Peran')->badge()->formatStateUsing(fn ($state) => User::ROLES[$state] ?? $state),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                // Pengguna yang pernah mengisi alur voucher tidak boleh dihapus (jejak audit keuangan); nonaktifkan saja.
                DeleteAction::make()->hidden(fn (User $record) => $record->is(auth()->user()) || FinanceVoucher::where('maker_id', $record->id)->orWhere('checker_id', $record->id)->orWhere('signer_id', $record->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
