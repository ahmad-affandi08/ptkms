<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\System\SystemServiceProvider;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru
        $this->app->register(SystemServiceProvider::class);
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function as(string $role, string ...$permissions): User
    {
        $user = User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
        $this->actingAs($user);

        return $user;
    }

    public function test_the_manajer_migration_adds_penjualan_kelola_once(): void
    {
        Access::sync();
        $role = Role::findByName(Access::MANAJER);
        $this->assertTrue($role->hasPermissionTo('penjualan.kelola'), 'bawaan baru');

        $role->revokePermissionTo('penjualan.kelola');
        $migration = require database_path('migrations/2026_12_31_130000_give_manajer_penjualan_kelola.php');
        $migration->up();
        $migration->up();
        $this->assertTrue(Role::findByName(Access::MANAJER)->fresh()->hasPermissionTo('penjualan.kelola'));
        $this->assertSame(1, $role->permissions()->where('name', 'penjualan.kelola')->count());

        $migration->down();
        $this->assertFalse(Role::findByName(Access::MANAJER)->fresh()->hasPermissionTo('penjualan.kelola'));
    }

    public function test_sync_is_repeatable_and_never_overwrites_what_was_edited_in_the_dashboard(): void
    {
        Access::sync();
        Role::findByName(Access::TEKNISI)->givePermissionTo('konten.kelola');
        Role::findByName(Access::KEUANGAN)->revokePermissionTo('voucher.buat');
        Permission::create(['name' => 'sisa.lama']);

        Access::sync();

        $this->assertTrue(Role::findByName(Access::TEKNISI)->hasPermissionTo('konten.kelola'));
        $this->assertFalse(Role::findByName(Access::KEUANGAN)->hasPermissionTo('voucher.buat'));
        $this->assertSame(Access::all(), Permission::orderBy('id')->pluck('name')->all(), 'izin yang tidak ada di katalog dihapus');
        $this->assertCount(count(Access::all()), Role::findByName(Access::DIREKTUR)->permissions, 'Direktur selalu memegang semua izin');
    }

    public function test_a_voucher_cannot_be_reviewed_or_signed_by_the_person_who_made_it(): void
    {
        $both = User::factory()->withRole(Access::KEUANGAN, 'voucher.periksa', 'voucher.tandatangan')->create();
        $voucher = FinanceVoucher::factory()->create(['maker_id' => $both->id, 'status' => 'submitted']);

        $this->assertTrue($both->can('voucher.periksa'));
        $this->assertFalse($voucher->canReviewBy($both));
        $this->assertFalse($voucher->fresh()->forceFill(['status' => 'approved'])->canSignBy($both));

        $other = User::factory()->withRole('', 'voucher.periksa')->create();
        $this->assertTrue($voucher->canReviewBy($other));

        $approved = FinanceVoucher::factory()->create(['status' => 'approved', 'checker_id' => $other->id]);
        $other->givePermissionTo('voucher.tandatangan');
        $this->assertFalse($approved->canSignBy($other), 'pemeriksa tidak boleh juga menandatangani');
    }

    public function test_roles_are_edited_in_the_dashboard_and_the_change_applies_at_once(): void
    {
        $this->as(Access::DIREKTUR);

        $this->post('/admin/roles', ['name' => 'Supervisor', 'permissions' => ['servis.kelola']])->assertRedirect('/admin/roles')->assertSessionHasNoErrors();

        $role = Role::findByName('Supervisor');
        $this->assertSame(['servis.kelola'], $role->permissions->pluck('name')->all());

        $user = User::factory()->create();
        $user->assignRole($role);
        $this->assertTrue($user->can('servis.kelola'));

        $this->put("/admin/roles/{$role->id}", ['name' => 'Supervisor', 'permissions' => []])->assertRedirect('/admin/roles');
        $this->assertFalse($user->fresh()->can('servis.kelola'));
    }

    public function test_only_the_roles_permission_opens_the_role_screen_and_system_roles_stay(): void
    {
        $this->as(Access::ADMIN_SISTEM);
        $this->get('/admin/roles')->assertForbidden();
        $this->post('/admin/roles', ['name' => 'Siluman', 'permissions' => []])->assertForbidden();
        $this->assertNull(Role::where('name', 'Siluman')->first());

        $this->as(Access::DIREKTUR);
        $this->get('/admin/roles')->assertOk();
        $teknisi = Role::findByName(Access::TEKNISI);
        $direktur = Role::findByName(Access::DIREKTUR);
        $this->get('/admin/roles')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->firstWhere('name', Access::TEKNISI)['delete_url'] === null
            && collect($rows)->firstWhere('name', Access::DIREKTUR)['url'] === null));

        $this->delete("/admin/roles/{$teknisi->id}")->assertForbidden();
        $this->get("/admin/roles/{$direktur->id}/edit")->assertForbidden();
        $this->put("/admin/roles/{$direktur->id}", ['name' => 'Direktur', 'permissions' => []])->assertForbidden();
        $this->delete("/admin/roles/{$direktur->id}")->assertForbidden();
        $this->assertCount(count(Access::all()), $direktur->fresh()->permissions, 'Direktur selalu memegang semua izin');
        $this->assertNotNull($teknisi->fresh());
    }

    public function test_a_role_cannot_be_given_rights_the_giver_does_not_hold(): void
    {
        // Pemegang peran.kelola yang bukan Direktur: hanya hak yang dipegangnya sendiri yang boleh diberikan.
        $this->as('', 'peran.kelola', 'servis.kelola');

        $this->post('/admin/roles', ['name' => 'Naik Hak', 'permissions' => ['servis.kelola', 'akuntansi.jurnal']])->assertSessionHasErrors('permissions.1');
        $this->assertNull(Role::where('name', 'Naik Hak')->first());
        $this->post('/admin/roles', ['name' => 'Wajar', 'permissions' => ['servis.kelola']])->assertSessionHasNoErrors();

        $this->get('/admin/roles/create')->assertInertia(fn (Assert $page) => $page->where('modules', fn ($modules) => collect($modules)->flatMap(fn ($m) => $m['items'])->where('held', true)->pluck('name')->sort()->values()->all() === ['peran.kelola', 'servis.kelola']));

        // Peran yang memuat hak di luar jangkauannya tidak bisa dibuka maupun diubah.
        $keuangan = Role::findByName(Access::KEUANGAN);
        $this->get("/admin/roles/{$keuangan->id}/edit")->assertForbidden();
        $this->put("/admin/roles/{$keuangan->id}", ['permissions' => ['servis.kelola']])->assertForbidden();
        $this->assertTrue($keuangan->fresh()->hasPermissionTo('akuntansi.jurnal'));
    }

    public function test_user_admin_cannot_touch_or_create_accounts_above_their_own_rights(): void
    {
        $direktur = User::factory()->withRole(Access::DIREKTUR)->create();
        $keuangan = User::factory()->withRole(Access::KEUANGAN)->create();
        $admin = $this->as(Access::ADMIN_SISTEM);

        $edit = ['name' => 'Diubah', 'email' => 'diubah@example.test', 'is_active' => true, 'roles' => [Role::findByName(Access::ADMIN_SISTEM)->id]];
        foreach ([$direktur, $keuangan] as $target) {
            $this->get("/admin/users/{$target->id}/edit")->assertForbidden();
            $this->put("/admin/users/{$target->id}", $edit)->assertForbidden();
            $this->delete("/admin/users/{$target->id}")->assertForbidden();
            $this->post("/admin/users/{$target->id}/toggle")->assertForbidden();
        }
        $this->assertTrue($direktur->fresh()->hasRole(Access::DIREKTUR));
        $this->assertTrue($keuangan->fresh()->is_active);

        // Peran Direktur bahkan tidak tersedia di pilihan.
        $this->get('/admin/users/create')->assertInertia(fn (Assert $page) => $page->where('roleOptions', fn ($options) => ! collect($options)->pluck('label')->contains(Access::DIREKTUR) && collect($options)->pluck('label')->contains(Access::ADMIN_SISTEM)));
        $this->post('/admin/users', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [Role::findByName(Access::DIREKTUR)->id]])->assertSessionHasErrors('roles.0');
        $this->assertFalse(User::where('email', 'x@example.test')->exists());

        $this->post('/admin/users', ['name' => 'Y', 'email' => 'y@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [Role::findByName(Access::ADMIN_SISTEM)->id]])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'y@example.test')->firstOrFail()->hasRole(Access::ADMIN_SISTEM));
        $this->assertTrue($admin->can('pengguna.kelola'));
    }

    public function test_service_admin_only_sees_and_creates_technician_accounts(): void
    {
        $tech = User::factory()->withRole(Access::TEKNISI)->create();
        $mixed = User::factory()->withRole(Access::TEKNISI)->create()->assignRole(Access::KEUANGAN);
        $other = User::factory()->withRole(Access::KEUANGAN)->create();
        $this->as(Access::ADMIN_OPERASIONAL);

        $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->pluck('id')->all() === [$tech->id]));

        $this->post('/admin/users', ['name' => 'Z', 'email' => 'z@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [Role::findByName(Access::KEUANGAN)->id]])->assertSessionHasErrors('roles.0');
        $this->assertFalse(User::where('email', 'z@example.test')->exists());
        $this->post('/admin/users', ['name' => 'Z', 'email' => 'z@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [Role::findByName(Access::TEKNISI)->id]])->assertSessionHasNoErrors();
        $this->assertTrue(User::where('email', 'z@example.test')->firstOrFail()->hasRole(Access::TEKNISI));
        $this->assertNotNull($mixed->fresh());
        $this->assertNotNull($other->fresh());
    }

    public function test_the_last_active_director_cannot_lose_the_role(): void
    {
        $solo = $this->as(Access::DIREKTUR);
        User::role(Access::DIREKTUR)->whereKeyNot($solo->id)->delete(); // seeder membuat satu Direktur

        $this->put("/admin/users/{$solo->id}", ['name' => $solo->name, 'email' => $solo->email, 'is_active' => true, 'roles' => [Role::findByName(Access::ADMIN_SISTEM)->id]])
            ->assertSessionHasErrors('roles');
        $this->assertTrue($solo->fresh()->hasRole(Access::DIREKTUR));

        // Direktur lain yang aktif membuat peran itu boleh dilepas.
        $second = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $this->put("/admin/users/{$solo->id}", ['name' => $solo->name, 'email' => $solo->email, 'is_active' => true, 'roles' => [Role::findByName(Access::DIREKTUR)->id, Role::findByName(Access::KEUANGAN)->id]])
            ->assertSessionHasNoErrors();
        $this->assertTrue($second->fresh()->hasRole(Access::DIREKTUR));
    }
}
