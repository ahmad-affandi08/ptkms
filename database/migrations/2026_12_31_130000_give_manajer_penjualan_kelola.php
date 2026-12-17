<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

// Manajer kini membuat penawaran dan pesanan miliknya sendiri (Access::defaults); peran Manajer yang sudah ada di database ikut diberi izinnya.
return new class extends Migration
{
    public function up(): void
    {
        $role = DB::table('roles')->where('name', 'Manajer')->where('guard_name', 'web')->value('id');
        $permission = DB::table('permissions')->where('name', 'penjualan.kelola')->where('guard_name', 'web')->value('id');
        if ($role && $permission) {
            DB::table('role_has_permissions')->insertOrIgnore(['role_id' => $role, 'permission_id' => $permission]);
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $role = DB::table('roles')->where('name', 'Manajer')->where('guard_name', 'web')->value('id');
        $permission = DB::table('permissions')->where('name', 'penjualan.kelola')->where('guard_name', 'web')->value('id');
        $role && $permission && DB::table('role_has_permissions')->where(['role_id' => $role, 'permission_id' => $permission])->delete();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
