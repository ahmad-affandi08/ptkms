<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Filament\Resources\RoleResource\Pages\ManageRoles;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Models\User;
use App\Support\Access;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    private function as(string $role): User
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);
        $this->actingAs($user);

        return $user;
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

        Livewire::test(ManageRoles::class)
            ->callAction('create', ['name' => 'Supervisor', 'perms' => ['servis' => ['servis.kelola'], 'sistem' => []]])
            ->assertHasNoActionErrors();

        $role = Role::findByName('Supervisor');
        $this->assertSame(['servis.kelola'], $role->permissions->pluck('name')->all());

        $user = User::factory()->create();
        $user->assignRole($role);
        $this->assertTrue($user->can('servis.kelola'));

        $role->revokePermissionTo('servis.kelola');
        $this->assertFalse($user->fresh()->can('servis.kelola'));
    }

    public function test_only_the_roles_permission_opens_the_role_screen_and_system_roles_stay(): void
    {
        $this->as(Access::ADMIN_SISTEM);
        $this->get('/admin/roles')->assertForbidden();

        $this->as(Access::DIREKTUR);
        $this->get('/admin/roles')->assertOk();
        $teknisi = Role::findByName(Access::TEKNISI);
        Livewire::test(ManageRoles::class)->assertTableActionHidden('delete', $teknisi)->assertTableActionHidden('edit', Role::findByName(Access::DIREKTUR));
    }

    public function test_user_admin_cannot_touch_or_create_accounts_above_their_own_rights(): void
    {
        $direktur = User::factory()->withRole(Access::DIREKTUR)->create();
        $keuangan = User::factory()->withRole(Access::KEUANGAN)->create();
        $admin = $this->as(Access::ADMIN_SISTEM);

        Livewire::test(ManageUsers::class)
            ->assertTableActionHidden('edit', $direktur)->assertTableActionHidden('delete', $direktur)
            ->assertTableActionHidden('edit', $keuangan);

        $options = Livewire::test(ManageUsers::class)->callAction('create', ['name' => 'X', 'email' => 'x@example.test', 'password' => 'long-enough-1', 'roles' => [Role::findByName(Access::DIREKTUR)->id]]);
        $options->assertHasActionErrors();
        $this->assertFalse(User::where('email', 'x@example.test')->exists());

        Livewire::test(ManageUsers::class)->callAction('create', ['name' => 'Y', 'email' => 'y@example.test', 'password' => 'long-enough-1', 'roles' => [Role::findByName(Access::ADMIN_SISTEM)->id]])->assertHasNoActionErrors();
        $this->assertTrue(User::where('email', 'y@example.test')->firstOrFail()->hasRole(Access::ADMIN_SISTEM));
        $this->assertTrue($admin->can('pengguna.kelola'));
    }

    public function test_service_admin_only_sees_and_creates_technician_accounts(): void
    {
        $tech = User::factory()->withRole(Access::TEKNISI)->create();
        $mixed = User::factory()->withRole(Access::TEKNISI)->create()->assignRole(Access::KEUANGAN);
        $other = User::factory()->withRole(Access::KEUANGAN)->create();
        $this->as(Access::ADMIN_OPERASIONAL);

        Livewire::test(ManageUsers::class)->assertCanSeeTableRecords([$tech])->assertCanNotSeeTableRecords([$mixed, $other]);

        Livewire::test(ManageUsers::class)->callAction('create', ['name' => 'Z', 'email' => 'z@example.test', 'password' => 'long-enough-1', 'roles' => [Role::findByName(Access::KEUANGAN)->id]])->assertHasActionErrors();
    }

    public function test_the_last_active_director_cannot_lose_the_role(): void
    {
        $solo = $this->as(Access::DIREKTUR);
        User::role(Access::DIREKTUR)->whereKeyNot($solo->id)->delete(); // seeder membuat satu Direktur

        Livewire::test(ManageUsers::class)
            ->callAction(TestAction::make('edit')->table($solo), ['roles' => [Role::findByName(Access::ADMIN_SISTEM)->id]])
            ->assertHasActionErrors();
        $this->assertTrue($solo->fresh()->hasRole(Access::DIREKTUR));
    }
}
