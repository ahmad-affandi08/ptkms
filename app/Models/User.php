<?php

namespace App\Models;

use App\Domain\Hr\Models\Employee;
use App\Models\Concerns\Audited;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;
use Spatie\Permission\Traits\HasRoles;

#[Fillable(['name', 'email', 'password', 'is_active'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable implements FilamentUser
{
    use Audited;

    /** @use HasFactory<UserFactory> */
    use HasFactory, HasRoles, Notifiable;

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_active' => 'boolean',
        ];
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->is_active;
    }

    /** @return HasOne<Employee, $this> */
    public function employee(): HasOne
    {
        return $this->hasOne(Employee::class);
    }

    /**
     * Karyawan yang datanya boleh dilihat: semua (null) bila punya izin penuh, selain itu diri sendiri plus bawahan bila punya izin tim.
     *
     * @return list<int>|null
     */
    public function employeeIdsFor(string $allPermission, ?string $teamPermission = null): ?array
    {
        if ($this->can($allPermission)) {
            return null;
        }
        $me = $this->employee;

        return ! $me ? [] : [$me->id, ...($teamPermission && $this->can($teamPermission) ? $me->subordinateIds() : [])];
    }

    /**
     * Pemilik data penjualan (sales) yang boleh dilihat: semua (null) bila punya izin penuh, selain itu diri sendiri plus bawahan.
     *
     * @return list<int>|null
     */
    public function ownerIdsFor(string $allPermission): ?array
    {
        if ($this->can($allPermission) || $this->can('penjualan.lihat-semua')) {
            return null;
        }
        $team = $this->can('penjualan.lihat-tim') && $this->employee
            ? Employee::whereIn('id', $this->employee->subordinateIds())->whereNotNull('user_id')->pluck('user_id')->map(fn ($id) => (int) $id)->all() : [];

        return [$this->id, ...array_values($team)];
    }

    /**
     * Akun aktif yang bisa diberi laporan servis.
     *
     * @param  Builder<User>  $query
     * @return Builder<User>
     */
    public function scopeTechnicians(Builder $query): Builder
    {
        return $query->permission('servis.kerjakan')->where('is_active', true);
    }

    /** Konten situs dan pesan masuk. */
    public function canManageContent(): bool
    {
        return $this->can('konten.kelola');
    }

    /** Membuat dan menugaskan laporan servis, serta mengelola teknisi. */
    public function canManageService(): bool
    {
        return $this->can('servis.kelola');
    }

    /** Hanya mengerjakan laporan yang ditugaskan kepadanya (tidak mengelola servis). */
    public function isTechnician(): bool
    {
        return ! $this->canManageService() && $this->can('servis.kerjakan');
    }

    /** Boleh membuka menu Keuangan: salah satu izin voucher cukup. */
    public function canViewFinance(): bool
    {
        return $this->canAny(['voucher.buat', 'voucher.periksa', 'voucher.tandatangan', 'voucher.lihat-semua']);
    }

    /** Melihat semua voucher, bukan hanya miliknya; pembuat murni hanya melihat vouchernya sendiri. */
    public function seesAllVouchers(): bool
    {
        return $this->canAny(['voucher.lihat-semua', 'voucher.periksa', 'voucher.tandatangan']);
    }

    /**
     * Hak akses yang dipegang pengguna ini (gabungan semua perannya).
     *
     * @return Collection<int, string>
     */
    public function permissionNames(): Collection
    {
        return $this->getAllPermissions()->pluck('name');
    }

    /** Boleh mengurus akun/peran lain hanya bila semua hak akses target juga dimilikinya (mencegah menaikkan diri sendiri). */
    public function outranks(User|Role $target): bool
    {
        $mine = $this->permissionNames();
        $theirs = $target instanceof Role ? $target->permissions->pluck('name') : $target->permissionNames();

        return $theirs->diff($mine)->isEmpty();
    }
}
