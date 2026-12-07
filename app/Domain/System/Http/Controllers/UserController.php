<?php

namespace App\Domain\System\Http\Controllers;

use App\Admin\Table;
use App\Domain\System\Http\Requests\UserRequest;
use App\Domain\System\Support\Accounts;
use App\Http\Controllers\Controller;
use App\Models\User;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $me = $request->user();

        return Inertia::render('admin/system/users/index', [
            'table' => Table::make(Accounts::visibleTo($me), $request)
                ->search(['name', 'email'])
                ->sortable(['name', 'email', 'is_active'])
                ->defaultSort('name', 'asc')
                ->filter('active', fn ($q, $v) => $q->where('is_active', $v === '1'))
                ->filter('role', fn ($q, $v) => $q->whereHas('roles', fn ($r) => $r->where('name', $v)))
                ->map(fn (User $user) => $this->row($user, $me))
                ->get(),
            'filterOptions' => ['active' => ['1' => 'Aktif', '0' => 'Nonaktif'], 'role' => Role::orderBy('name')->pluck('name', 'name')->all()],
            'urls' => ['create' => route('admin.system.users.create')],
        ]);
    }

    public function create(Request $request): Response
    {
        $me = $request->user();
        $roles = Accounts::assignableRoles($me);

        return $this->form($this->options($roles), [
            'id' => null, 'name' => '', 'email' => '', 'is_active' => true,
            // Pengelola teknisi hanya boleh membuat akun Teknisi, jadi perannya langsung terisi.
            'roles' => $me->can('pengguna.kelola') ? [] : $roles->keys()->map(fn ($id) => (string) $id)->all(),
        ], route('admin.system.users.store'));
    }

    public function store(UserRequest $request): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($data) {
            $user = User::create(Arr::only($data, ['name', 'email', 'password', 'is_active']));
            $user->syncRoles(Role::whereKey($data['roles'])->get());
        });

        return redirect()->route('admin.system.users.index')->with('success', 'Pengguna ditambahkan.');
    }

    public function edit(Request $request, string $user): Response
    {
        $target = $this->find($request, $user);

        return $this->form($this->options(Accounts::assignableRoles($request->user())), [
            'id' => $target->id, 'name' => $target->name, 'email' => $target->email, 'is_active' => $target->is_active,
            'roles' => $target->roles->pluck('id')->map(fn ($id) => (string) $id)->all(),
        ], route('admin.system.users.update', $target->id));
    }

    public function update(UserRequest $request, string $user): RedirectResponse
    {
        $target = $request->target() ?? abort(404);
        $data = $request->validated();
        DB::transaction(function () use ($target, $data, $request) {
            $target->update(array_filter(Arr::only($data, ['name', 'email', 'password', 'is_active']), fn ($v) => $v !== null));
            $target->syncRoles(Role::whereKey($data['roles'])->get());
            // Kata sandi tidak masuk log perubahan model, jadi reset oleh admin dicatat sendiri (siapa, akun siapa, kapan).
            filled($data['password'] ?? null) && activity('akses')->causedBy($request->user())->performedOn($target)->event('password_reset')->log("Kata sandi {$target->email} diatur ulang oleh admin");
        });

        return redirect()->route('admin.system.users.index')->with('success', 'Pengguna disimpan.');
    }

    public function destroy(Request $request, string $user): RedirectResponse
    {
        $target = $this->find($request, $user);
        abort_if($target->is($request->user()), 403);
        if (Accounts::hasVoucherHistory($target)) {
            throw new DomainException('Pengguna ini punya riwayat voucher dan tidak bisa dihapus; nonaktifkan saja.');
        }
        $target->delete();

        return redirect()->route('admin.system.users.index')->with('success', 'Pengguna dihapus.');
    }

    /** Nonaktifkan atau aktifkan kembali akun (akun nonaktif langsung dikeluarkan dari panel). */
    public function toggle(Request $request, string $user): RedirectResponse
    {
        $target = $this->find($request, $user);
        if ($target->is($request->user())) {
            throw new DomainException('Anda tidak bisa menonaktifkan akun sendiri.');
        }
        if ($target->is_active && Accounts::isLastDirector($target)) {
            throw new DomainException('Harus ada minimal satu Direktur aktif.');
        }
        $target->update(['is_active' => ! $target->is_active]);

        return back()->with('success', $target->is_active ? 'Akun diaktifkan.' : 'Akun dinonaktifkan.');
    }

    /** Akun di luar cakupan → 404; di atas hak akses pengguna ini → 403 (mencegah admin menguasai akun Direktur). */
    private function find(Request $request, string $id): User
    {
        $target = Accounts::visibleTo($request->user())->findOrFail($id);
        abort_unless(Accounts::manageable($request->user(), $target), 403);

        return $target;
    }

    /**
     * Larik {value,label} (bukan peta) supaya urutan nama tidak diacak oleh kunci numerik.
     *
     * @param  Collection<int, string>  $roles
     * @return list<array{value: string, label: string}>
     */
    private function options(Collection $roles): array
    {
        return array_values($roles->map(fn (string $name, int $id) => ['value' => (string) $id, 'label' => $name])->all());
    }

    /** @return array<string, mixed> */
    private function row(User $user, User $me): array
    {
        $manageable = Accounts::manageable($me, $user);
        $self = $user->is($me);

        return [
            'id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'is_active' => $user->is_active,
            'roles' => $user->roles->pluck('name')->all(),
            'url' => $manageable ? route('admin.system.users.edit', $user->id) : null,
            'toggle_url' => $manageable && ! $self ? route('admin.system.users.toggle', $user->id) : null,
            'delete_url' => $manageable && ! $self && ! Accounts::hasVoucherHistory($user) ? route('admin.system.users.destroy', $user->id) : null,
        ];
    }

    /**
     * @param  list<array{value: string, label: string}>  $roles
     * @param  array<string, mixed>  $user
     */
    private function form(array $roles, array $user, string $action): Response
    {
        return Inertia::render('admin/system/users/form', [
            'user' => $user,
            'roleOptions' => $roles,
            'urls' => ['index' => route('admin.system.users.index'), 'submit' => $action],
        ]);
    }
}
