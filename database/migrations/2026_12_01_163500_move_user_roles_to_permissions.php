<?php

use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    /** Kolom `role` lama (satu peran per pengguna) diganti peran Spatie; pengguna lama dipetakan ke peran baru yang setara. */
    private const MAP = [
        'admin' => [Access::DIREKTUR],
        'service_admin' => [Access::ADMIN_OPERASIONAL],
        'technician' => [Access::TEKNISI],
        'finance_maker' => [Access::KEUANGAN],
        'finance_checker' => [Access::KEUANGAN, Access::MANAJER],
        'finance_signer' => [Access::DIREKTUR],
        'editor' => ['Editor Konten'],
    ];

    public function up(): void
    {
        Access::sync();

        if (DB::table('users')->where('role', 'editor')->exists()) {
            Role::findOrCreate('Editor Konten', 'web')->givePermissionTo('konten.kelola');
        }

        foreach (DB::table('users')->get(['id', 'role']) as $row) {
            User::whereKey($row->id)->first()?->assignRole(self::MAP[$row->role] ?? []);
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('role'));
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->string('role')->default('editor'));

        foreach (User::with('roles')->get() as $user) {
            $names = $user->roles->pluck('name');
            $old = $names->contains(Access::DIREKTUR) ? 'admin' : ($names->contains(Access::ADMIN_OPERASIONAL) ? 'service_admin' : ($names->contains(Access::TEKNISI) ? 'technician' : ($names->contains(Access::KEUANGAN) ? 'finance_maker' : 'editor')));
            DB::table('users')->where('id', $user->id)->update(['role' => $old]);
        }
    }
};
