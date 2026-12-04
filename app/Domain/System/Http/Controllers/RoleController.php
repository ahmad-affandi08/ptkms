<?php

namespace App\Domain\System\Http\Controllers;

use App\Admin\Table;
use App\Domain\System\Http\Requests\RoleRequest;
use App\Domain\System\Support\Accounts;
use App\Http\Controllers\Controller;
use App\Support\Access;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

/** Peran dan hak akses diatur di sini; daftar izinnya sendiri berasal dari katalog di App\Support\Access. */
class RoleController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('admin/system/roles/index', [
            'table' => Table::make(Role::query()->with('permissions')->withCount(['users', 'permissions']), $request)
                ->search(['name'])
                ->sortable(['name'])
                ->defaultSort('name', 'asc')
                ->map(function (Role $role) use ($me) {
                    $editable = Accounts::roleEditable($me, $role);

                    return [
                        'id' => $role->id, 'name' => $role->name, 'system' => $this->system($role),
                        'users_count' => $role->users_count, 'permissions_count' => $role->permissions_count,
                        'url' => $editable ? route('admin.system.roles.edit', $role) : null,
                        'delete_url' => ! $this->system($role) && $role->users_count === 0 && $editable ? route('admin.system.roles.destroy', $role) : null,
                    ];
                })->get(),
            'urls' => ['create' => route('admin.system.roles.create')],
        ]);
    }

    public function create(Request $request): Response
    {
        return $this->form($request, ['id' => null, 'name' => '', 'system' => false, 'permissions' => []], route('admin.system.roles.store'));
    }

    public function store(RoleRequest $request): RedirectResponse
    {
        $this->persist($request, new Role(['guard_name' => 'web']));

        return redirect()->route('admin.system.roles.index')->with('success', 'Peran ditambahkan.');
    }

    public function edit(Request $request, Role $role): Response
    {
        abort_unless(Accounts::roleEditable($request->user(), $role), 403);

        return $this->form($request, [
            'id' => $role->id, 'name' => $role->name, 'system' => $this->system($role), 'permissions' => $role->permissions->pluck('name')->all(),
        ], route('admin.system.roles.update', $role));
    }

    public function update(RoleRequest $request, Role $role): RedirectResponse
    {
        $this->persist($request, $role); // RoleRequest::authorize sudah menolak peran yang tak boleh diubah

        return redirect()->route('admin.system.roles.index')->with('success', 'Peran disimpan.');
    }

    public function destroy(Request $request, Role $role): RedirectResponse
    {
        abort_if($this->system($role) || ! Accounts::roleEditable($request->user(), $role), 403);
        // Peran yang masih dipakai tidak boleh dihapus; lepaskan dulu dari penggunanya.
        if ($role->users()->exists()) {
            throw new DomainException('Peran masih dipakai pengguna; lepaskan dulu dari penggunanya.');
        }
        $role->delete();

        return redirect()->route('admin.system.roles.index')->with('success', 'Peran dihapus.');
    }

    private function persist(RoleRequest $request, Role $role): void
    {
        $data = $request->validated();
        $this->system($role) || $role->name = $data['name'];
        $role->save();

        $role->syncPermissions($data['permissions'] ?? []);
        Log::info('Hak akses peran diubah', ['role' => $role->name, 'by' => $request->user()->id, 'permissions' => $role->permissions->pluck('name')->all()]);
    }

    private function system(Role $role): bool
    {
        return in_array($role->name, Access::SYSTEM_ROLES, true);
    }

    /** @param  array<string, mixed>  $role */
    private function form(Request $request, array $role, string $action): Response
    {
        $me = $request->user();

        return Inertia::render('admin/system/roles/form', [
            'role' => $role,
            // Matriks izin per modul; yang tidak dipegang pengguna ini tampil terkunci.
            'modules' => collect(Access::PERMISSIONS)->map(fn (array $items, string $module) => [
                'module' => $module,
                'items' => collect($items)->map(fn (string $label, string $name) => ['name' => $name, 'label' => $label, 'held' => $me->can($name)])->values()->all(),
            ])->values()->all(),
            'urls' => ['index' => route('admin.system.roles.index'), 'submit' => $action],
        ]);
    }
}
