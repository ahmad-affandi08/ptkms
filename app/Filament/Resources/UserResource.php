<?php

namespace App\Filament\Resources;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\User;
use App\Support\Access;
use BackedEnum;
use Closure;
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
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Role;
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
        return auth()->user() instanceof User && auth()->user()->canAny(['pengguna.kelola', 'pengguna.kelola-teknisi']);
    }

    /** Pengelola penuh melihat semua akun; pengelola teknisi hanya akun yang satu-satunya perannya Teknisi. */
    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()->with('roles');

        return auth()->user()->can('pengguna.kelola') ? $query
            : $query->whereHas('roles', fn ($q) => $q->where('name', Access::TEKNISI))->whereDoesntHave('roles', fn ($q) => $q->where('name', '!=', Access::TEKNISI));
    }

    /** Akun hanya boleh diubah/dihapus oleh orang yang memegang semua hak akses akun itu (mencegah admin menguasai akun Direktur). */
    public static function canEdit(Model $record): bool
    {
        return $record instanceof User && auth()->user()->outranks($record);
    }

    public static function canDelete(Model $record): bool
    {
        return $record instanceof User && auth()->user()->outranks($record);
    }

    /**
     * Peran yang boleh dipilih: yang hak aksesnya tidak melebihi milik pengguna ini.
     *
     * @return array<int, string>
     */
    private static function assignableRoles(): array
    {
        $me = auth()->user();

        return Role::with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => $me->outranks($role) && ($me->can('pengguna.kelola') || $role->name === Access::TEKNISI))
            ->pluck('name', 'id')->all();
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(2)->components([
            TextInput::make('name')->label('Nama')->required(),
            TextInput::make('email')->email()->required()->unique(ignoreRecord: true),
            Select::make('roles')->label('Peran')->multiple()->preload()->required()
                ->relationship('roles', 'name', fn (Builder $query) => $query->whereKey(array_keys(self::assignableRoles())))
                ->default(fn () => auth()->user()->can('pengguna.kelola') ? [] : [Role::findByName(Access::TEKNISI)->id])
                ->helperText('Satu orang boleh punya beberapa peran; hak aksesnya digabungkan. Hanya peran yang tidak melebihi hak akses Anda yang tampil.')
                ->rule(fn (?User $record) => function (string $attribute, $value, Closure $fail) use ($record) {
                    // Akun Direktur terakhir tidak boleh kehilangan perannya, supaya sistem selalu punya pemegang kendali penuh.
                    $direktur = Role::findByName(Access::DIREKTUR);
                    if ($record?->hasRole(Access::DIREKTUR) && ! in_array($direktur->id, (array) $value) && ! $direktur->users()->where('is_active', true)->whereKeyNot($record->id)->exists()) {
                        $fail('Harus ada minimal satu Direktur aktif.');
                    }
                }),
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
                TextColumn::make('roles.name')->label('Peran')->badge(),
                IconColumn::make('is_active')->label('Aktif')->boolean(),
            ])
            ->recordActions([
                EditAction::make(),
                // Pengguna yang pernah mengisi alur voucher tidak boleh dihapus (jejak audit keuangan); nonaktifkan saja.
                DeleteAction::make()->hidden(fn (User $record) => $record->is(auth()->user()) || ! auth()->user()->outranks($record) || FinanceVoucher::where('maker_id', $record->id)->orWhere('checker_id', $record->id)->orWhere('signer_id', $record->id)->exists()),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
