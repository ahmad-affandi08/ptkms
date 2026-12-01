<?php

namespace App\Filament\Resources;

use App\Filament\Resources\RoleResource\Pages\ManageRoles;
use App\Models\User;
use App\Support\Access;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use UnitEnum;

/** Peran dan hak akses diatur di sini; daftar izinnya sendiri berasal dari katalog di App\Support\Access. */
class RoleResource extends Resource
{
    protected static ?string $model = Role::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static string|UnitEnum|null $navigationGroup = 'Sistem';

    protected static ?string $modelLabel = 'Peran';

    protected static ?string $pluralModelLabel = 'Peran & hak akses';

    public static function canAccess(): bool
    {
        return auth()->user() instanceof User && auth()->user()->can('peran.kelola');
    }

    /** Hanya peran yang hak aksesnya tidak melebihi milik sendiri yang boleh diubah (Direktur tidak pernah diubah: selalu memegang semua). */
    private static function editable(Role $role): bool
    {
        return $role->name !== Access::DIREKTUR && auth()->user()->outranks($role);
    }

    private static function system(?Model $role): bool
    {
        return $role instanceof Role && in_array($role->name, Access::SYSTEM_ROLES, true);
    }

    /** @param array<string, mixed> $data */
    public static function save(?Role $role, array $data): Role
    {
        $role ??= new Role(['guard_name' => 'web']);
        self::system($role) || $role->name = $data['name'];
        $role->save();

        $role->syncPermissions(array_filter(Arr::flatten($data['perms'] ?? []), fn ($name) => auth()->user()->can($name)));
        Log::info('Hak akses peran diubah', ['role' => $role->name, 'by' => auth()->id(), 'permissions' => $role->permissions->pluck('name')->all()]);

        return $role;
    }

    public static function form(Schema $schema): Schema
    {
        $sections = collect(Access::PERMISSIONS)->map(fn (array $items, string $module) => Section::make($module)->compact()->schema([
            CheckboxList::make('perms.'.Str::slug($module))->hiddenLabel()->options($items)
                ->disableOptionWhen(fn (string $value) => ! auth()->user()->can($value)),
        ]))->values()->all();

        return $schema->columns(1)->components([
            TextInput::make('name')->label('Nama peran')->required()->maxLength(60)
                ->unique(ignoreRecord: true, modifyRuleUsing: fn ($rule) => $rule->where('guard_name', 'web'))
                ->disabled(fn (?Model $record) => self::system($record))
                ->dehydrated(fn (?Model $record) => ! self::system($record))
                ->helperText('Peran bawaan tidak bisa diganti namanya atau dihapus. Hak akses yang tidak Anda miliki tidak bisa Anda berikan.'),
            ...$sections,
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->withCount(['users', 'permissions']))
            ->columns([
                TextColumn::make('name')->label('Peran')->searchable(),
                TextColumn::make('users_count')->label('Pengguna'),
                TextColumn::make('permissions_count')->label('Hak akses'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (Role $record) => self::editable($record))
                    ->mutateRecordDataUsing(function (array $data, Role $record) {
                        $names = $record->permissions->pluck('name');
                        $data['perms'] = collect(Access::PERMISSIONS)->mapWithKeys(fn ($items, $module) => [Str::slug($module) => $names->intersect(array_keys($items))->values()->all()])->all();

                        return $data;
                    })
                    ->using(fn (Role $record, array $data) => self::save($record, $data)),
                // Peran yang masih dipakai tidak boleh dihapus; lepaskan dulu dari penggunanya.
                DeleteAction::make()->visible(fn (Role $record) => ! self::system($record) && $record->users_count === 0 && self::editable($record)),
            ]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageRoles::route('/')];
    }
}
