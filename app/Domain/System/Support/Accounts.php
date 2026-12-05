<?php

namespace App\Domain\System\Support;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Spatie\Permission\Models\Role;

/** Aturan siapa boleh melihat dan mengurus akun mana (dipakai controller dan FormRequest pengguna). */
final class Accounts
{
    /**
     * Pengelola penuh melihat semua akun; pengelola teknisi hanya akun yang satu-satunya perannya Teknisi.
     *
     * @return Builder<User>
     */
    public static function visibleTo(User $me): Builder
    {
        $query = User::query()->with('roles');

        return $me->can('pengguna.kelola') ? $query
            : $query->whereHas('roles', fn ($q) => $q->where('name', Access::TEKNISI))->whereDoesntHave('roles', fn ($q) => $q->where('name', '!=', Access::TEKNISI));
    }

    /**
     * Peran yang boleh dipilih: yang hak aksesnya tidak melebihi milik pengguna ini.
     *
     * @return Collection<int, string> id => nama
     */
    public static function assignableRoles(User $me): Collection
    {
        return Role::with('permissions')->orderBy('name')->get()
            ->filter(fn (Role $role) => $me->can('pengguna.kelola') ? $me->outranks($role) : $role->name === Access::TEKNISI)
            ->pluck('name', 'id');
    }

    /**
     * Akun ini boleh diubah/dihapus/dinonaktifkan oleh pengguna ini. Pengelola penuh harus memegang semua hak akses akun itu (mencegah admin menguasai
     * akun Direktur); pengelola teknisi hanya melihat akun yang satu-satunya perannya Teknisi, jadi selalu boleh mengurusnya.
     */
    public static function manageable(User $me, User $target): bool
    {
        return $me->can('pengguna.kelola') ? $me->outranks($target) : true;
    }

    /** Pengguna yang pernah mengisi alur voucher tidak boleh dihapus (jejak audit keuangan); nonaktifkan saja. */
    public static function hasVoucherHistory(User $user): bool
    {
        return FinanceVoucher::where('maker_id', $user->id)->orWhere('checker_id', $user->id)->orWhere('signer_id', $user->id)->exists();
    }

    /**
     * SDM mematikan akun login saat karyawan berhenti (termasuk staf keuangan dan teknisi). Akun pengelola tertinggi (peran Direktur atau pemegang
     * pengguna.kelola) dan Direktur aktif terakhir hanya boleh dimatikan dan ditautkan oleh pengelola pengguna yang hak aksesnya mencakup akun itu.
     */
    public static function offboardable(User $me, User $target): bool
    {
        if (self::isLastDirector($target)) {
            return false;
        }

        return ! ($target->hasRole(Access::DIREKTUR) || $target->can('pengguna.kelola')) || ($me->can('pengguna.kelola') && $me->outranks($target));
    }

    /** True bila tidak ada Direktur aktif lain selain akun ini (akun ini tidak boleh kehilangan peran atau dinonaktifkan). */
    public static function isLastDirector(User $user): bool
    {
        return $user->hasRole(Access::DIREKTUR)
            && ! User::role(Access::DIREKTUR)->where('is_active', true)->whereKeyNot($user->id)->exists();
    }

    /** Hanya peran yang hak aksesnya tidak melebihi milik sendiri yang boleh diubah (Direktur tidak pernah diubah: selalu memegang semua). */
    public static function roleEditable(User $me, Role $role): bool
    {
        return $role->name !== Access::DIREKTUR && $me->outranks($role);
    }
}
