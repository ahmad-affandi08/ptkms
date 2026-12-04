<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\System\SystemServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/** Layar domain Sistem: pengguna, peran, log audit, dan pengaturan situs (selain aturan hak akses di AccessControlTest). */
class SystemScreensTest extends TestCase
{
    use RefreshDatabase;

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

    private function roleId(string $name): int
    {
        return Role::findByName($name)->id;
    }

    // --- Navigasi ---

    public function test_the_navigation_lists_system_and_company_entries_by_permission(): void
    {
        // Grup Perusahaan juga memuat menu domain lain (Legalitas, FAQ, ...); hanya menu System yang diperiksa.
        $own = ['Pengaturan Situs', 'Pengguna', 'Peran & hak akses', 'Log audit'];
        $nav = fn (User $u) => collect(Registry::nav($u, Request::create('/admin')))
            ->mapWithKeys(fn ($g) => [$g['group'] => collect($g['items'])->pluck('label')->filter(fn ($l) => in_array($l, $own, true))->values()->all()])->filter()->all();

        $this->assertSame(['Perusahaan' => ['Pengaturan Situs'], 'Sistem' => ['Pengguna', 'Peran & hak akses', 'Log audit']], $nav(User::factory()->withRole(Access::DIREKTUR)->create()));
        $this->assertSame(['Perusahaan' => ['Pengaturan Situs'], 'Sistem' => ['Pengguna']], $nav(User::factory()->withRole(Access::ADMIN_SISTEM)->create()));
        $this->assertSame(['Sistem' => ['Pengguna']], $nav(User::factory()->withRole(Access::ADMIN_OPERASIONAL)->create()));
        $this->assertSame([], $nav(User::factory()->withRole(Access::KARYAWAN)->create()));
    }

    public function test_guests_and_unpermitted_users_cannot_open_any_system_screen(): void
    {
        foreach (['users', 'users/create', 'roles', 'roles/create', 'activity-log', 'site-settings'] as $path) {
            $this->get("/admin/{$path}")->assertRedirect('/admin/login');
        }

        $this->as(Access::KARYAWAN);
        foreach (['users', 'users/create', 'roles', 'roles/create', 'activity-log', 'site-settings'] as $path) {
            $this->get("/admin/{$path}")->assertForbidden();
        }
        $this->post('/admin/users', ['name' => 'X'])->assertForbidden();
        $this->post('/admin/roles', ['name' => 'X'])->assertForbidden();
        $this->put('/admin/site-settings', ['company_name' => 'X'])->assertForbidden();
    }

    // --- Pengguna ---

    public function test_the_user_list_shows_roles_status_and_only_the_actions_the_viewer_may_use(): void
    {
        $director = User::factory()->withRole(Access::DIREKTUR)->create(['name' => 'Direktur Utama']);
        $keuangan = User::factory()->withRole(Access::KEUANGAN)->create(['name' => 'Bu Keuangan', 'is_active' => false]);
        $staff = User::factory()->withRole(Access::KARYAWAN)->create(['name' => 'Pak Staf']);
        $admin = $this->as(Access::ADMIN_SISTEM);

        // Admin sistem tidak memegang hak Direktur maupun Keuangan, jadi hanya akun yang hak aksesnya tercakup yang bisa diubah.
        $this->get('/admin/users')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/system/users/index')->has('urls.create')->has('filterOptions.role')->where('table.data', function ($rows) use ($director, $keuangan, $staff, $admin) {
                $rows = collect($rows);
                $of = fn (User $u) => $rows->firstWhere('id', $u->id);

                return $of($director)['roles'] === [Access::DIREKTUR]
                    && array_values(array_filter([$of($director)['url'], $of($director)['toggle_url'], $of($director)['delete_url'], $of($keuangan)['url']])) === []
                    && $of($keuangan)['is_active'] === false
                    && str_ends_with($of($staff)['url'], "/users/{$staff->id}/edit") && $of($staff)['toggle_url'] !== null && $of($staff)['delete_url'] !== null
                    && $of($admin)['toggle_url'] === null && $of($admin)['delete_url'] === null;
            }));

        $this->get('/admin/users?filters[active]=0')->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get('/admin/users?search='.urlencode('Utama'))->assertInertia(fn (Assert $page) => $page->where('table.data.0.name', 'Direktur Utama'));
        $this->get('/admin/users?filters[role]='.urlencode(Access::KEUANGAN))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get('/admin/users?sort=name&dir=asc')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->pluck('name')->all() === collect($rows)->pluck('name')->sort(SORT_FLAG_CASE | SORT_STRING)->values()->all()));
    }

    public function test_a_user_can_be_created_edited_with_or_without_a_new_password_and_deactivated(): void
    {
        $this->as(Access::DIREKTUR);

        $this->get('/admin/users/create')->assertInertia(fn (Assert $page) => $page->component('admin/system/users/form')->where('user.id', null)->where('user.is_active', true)->has('roleOptions'));

        $this->post('/admin/users', ['name' => 'Budi', 'email' => 'budi@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [$this->roleId(Access::KEUANGAN)]])
            ->assertRedirect('/admin/users')->assertSessionHas('success');
        $budi = User::where('email', 'budi@example.test')->firstOrFail();
        $this->assertTrue($budi->hasRole(Access::KEUANGAN));
        $this->assertTrue($budi->is_active);
        $hash = $budi->password;

        $this->get("/admin/users/{$budi->id}/edit")->assertInertia(fn (Assert $page) => $page->where('user.email', 'budi@example.test')->where('user.roles', [(string) $this->roleId(Access::KEUANGAN)]));

        $this->put("/admin/users/{$budi->id}", ['name' => 'Budi S', 'email' => 'budi@example.test', 'password' => '', 'is_active' => true, 'roles' => [$this->roleId(Access::SALES), $this->roleId(Access::KEUANGAN)]])->assertRedirect('/admin/users');
        $this->assertSame($hash, $budi->fresh()->password, 'kata sandi kosong berarti tidak diganti');
        $this->assertEqualsCanonicalizing([Access::SALES, Access::KEUANGAN], $budi->fresh()->getRoleNames()->all());

        $this->put("/admin/users/{$budi->id}", ['name' => 'Budi S', 'email' => 'budi@example.test', 'password' => 'another-long-pass', 'is_active' => false, 'roles' => [$this->roleId(Access::SALES)]])->assertRedirect('/admin/users');
        $budi->refresh();
        $this->assertNotSame($hash, $budi->password);
        $this->assertFalse($budi->is_active);
    }

    public function test_user_input_is_validated(): void
    {
        $other = User::factory()->create(['email' => 'dipakai@example.test']);
        $this->as(Access::DIREKTUR);
        $keuangan = $this->roleId(Access::KEUANGAN);

        $this->post('/admin/users', ['name' => '', 'email' => 'bukan-email', 'password' => 'pendek', 'is_active' => true, 'roles' => []])->assertSessionHasErrors(['name', 'email', 'password', 'roles']);
        $this->post('/admin/users', ['name' => 'A', 'email' => 'dipakai@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [$keuangan]])->assertSessionHasErrors('email');
        $this->post('/admin/users', ['name' => 'A', 'email' => 'a@example.test', 'is_active' => true, 'roles' => [$keuangan]])->assertSessionHasErrors('password');
        $this->post('/admin/users', ['name' => 'A', 'email' => 'a@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [99999]])->assertSessionHasErrors('roles.0');
        $this->assertFalse(User::where('email', 'a@example.test')->exists());

        $this->put("/admin/users/{$other->id}", ['name' => 'A', 'email' => $other->email, 'password' => 'x', 'is_active' => true, 'roles' => [$keuangan]])->assertSessionHasErrors('password');
    }

    public function test_deactivating_deleting_and_the_voucher_history_rule(): void
    {
        $me = $this->as(Access::DIREKTUR);
        $plain = User::factory()->withRole(Access::SALES)->create(['is_active' => true]);
        $maker = User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]);
        FinanceVoucher::factory()->create(['maker_id' => $maker->id]);

        $this->from('/admin/users')->post("/admin/users/{$plain->id}/toggle")->assertRedirect('/admin/users')->assertSessionHas('success');
        $this->assertFalse($plain->fresh()->is_active);
        $this->post("/admin/users/{$plain->id}/toggle")->assertSessionHas('success');
        $this->assertTrue($plain->fresh()->is_active);

        $this->post("/admin/users/{$me->id}/toggle")->assertSessionHas('error');
        $this->delete("/admin/users/{$me->id}")->assertForbidden();

        $this->delete("/admin/users/{$maker->id}")->assertSessionHas('error');
        $this->assertTrue($maker->fresh()->exists);
        $this->get('/admin/users')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->firstWhere('id', $maker->id)['delete_url'] === null && collect($rows)->firstWhere('id', $plain->id)['delete_url'] !== null));

        $this->delete("/admin/users/{$plain->id}")->assertRedirect('/admin/users')->assertSessionHas('success');
        $this->assertNull(User::find($plain->id));
    }

    public function test_the_last_active_director_cannot_be_deactivated_but_another_one_can(): void
    {
        $first = $this->as(Access::DIREKTUR);
        User::role(Access::DIREKTUR)->whereKeyNot($first->id)->delete();
        $second = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);

        $this->post("/admin/users/{$second->id}/toggle")->assertSessionHas('success');
        $this->assertFalse($second->fresh()->is_active);

        // Hanya satu Direktur aktif tersisa: menonaktifkannya lewat formulir ditolak.
        $this->actingAs(User::factory()->withRole(Access::ADMIN_SISTEM, ...Access::all())->create(['is_active' => true]));
        $this->put("/admin/users/{$first->id}", ['name' => $first->name, 'email' => $first->email, 'is_active' => false, 'roles' => [$this->roleId(Access::DIREKTUR)]])->assertSessionHasErrors('is_active');
        $this->post("/admin/users/{$first->id}/toggle")->assertSessionHas('error');
        $this->assertTrue($first->fresh()->is_active);
    }

    public function test_the_technician_manager_sees_a_404_for_accounts_outside_its_scope(): void
    {
        $mixed = User::factory()->withRole(Access::TEKNISI)->create()->assignRole(Access::KEUANGAN);
        $this->as(Access::ADMIN_OPERASIONAL);

        $this->get("/admin/users/{$mixed->id}/edit")->assertNotFound();
        $this->put("/admin/users/{$mixed->id}", ['name' => 'X', 'email' => 'x@example.test', 'is_active' => true, 'roles' => [$this->roleId(Access::TEKNISI)]])->assertNotFound();
        $this->delete("/admin/users/{$mixed->id}")->assertNotFound();
        $this->post("/admin/users/{$mixed->id}/toggle")->assertNotFound();

        $this->get('/admin/users/create')->assertInertia(fn (Assert $page) => $page->where('user.roles', [(string) $this->roleId(Access::TEKNISI)])->where('roleOptions', [['value' => (string) $this->roleId(Access::TEKNISI), 'label' => Access::TEKNISI]]));
        $this->post('/admin/users', ['name' => 'Tek', 'email' => 'tek@example.test', 'password' => 'long-enough-1', 'is_active' => true, 'roles' => [$this->roleId(Access::TEKNISI)]])->assertRedirect('/admin/users');
        $tek = User::where('email', 'tek@example.test')->firstOrFail();
        $this->assertTrue($tek->hasRole(Access::TEKNISI));

        $this->put("/admin/users/{$tek->id}", ['name' => 'Tek Baru', 'email' => 'tek@example.test', 'is_active' => true, 'roles' => [$this->roleId(Access::KEUANGAN)]])->assertSessionHasErrors('roles.0');
        $this->put("/admin/users/{$tek->id}", ['name' => 'Tek Baru', 'email' => 'tek@example.test', 'is_active' => true, 'roles' => [$this->roleId(Access::TEKNISI)]])->assertRedirect('/admin/users');
        $this->assertSame('Tek Baru', $tek->fresh()->name);
        $this->post("/admin/users/{$tek->id}/toggle")->assertSessionHas('success');
        $this->delete("/admin/users/{$tek->id}")->assertRedirect('/admin/users');
    }

    // --- Peran ---

    public function test_the_role_list_and_the_permission_matrix(): void
    {
        $this->as(Access::DIREKTUR);

        $this->get('/admin/roles')->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/system/roles/index')
            ->where('table.data', function ($rows) {
                $rows = collect($rows);
                $direktur = $rows->firstWhere('name', Access::DIREKTUR);
                $teknisi = $rows->firstWhere('name', Access::TEKNISI);

                return $direktur['system'] && $direktur['url'] === null && $direktur['delete_url'] === null
                    && $direktur['permissions_count'] === count(Access::all())
                    && $teknisi['system'] && $teknisi['url'] !== null && $teknisi['delete_url'] === null;
            }));

        $this->get('/admin/roles?search=tekn')->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get('/admin/roles/create')->assertInertia(fn (Assert $page) => $page->component('admin/system/roles/form')
            ->where('role.id', null)->has('modules', count(Access::PERMISSIONS))->where('modules.0.module', 'Konten situs')->where('modules.0.items.0', ['name' => 'konten.kelola', 'label' => 'Mengelola konten situs publik dan pesan masuk', 'held' => true]));
    }

    public function test_roles_are_created_renamed_and_deleted_with_their_rules(): void
    {
        $this->as(Access::DIREKTUR);
        $teknisi = Role::findByName(Access::TEKNISI);

        $this->post('/admin/roles', ['name' => 'Supervisor', 'permissions' => ['servis.kelola', 'servis.hapus']])->assertRedirect('/admin/roles')->assertSessionHas('success');
        $supervisor = Role::findByName('Supervisor');
        $this->assertEqualsCanonicalizing(['servis.kelola', 'servis.hapus'], $supervisor->permissions->pluck('name')->all());

        $this->post('/admin/roles', ['name' => 'Supervisor', 'permissions' => []])->assertSessionHasErrors('name');
        $this->post('/admin/roles', ['name' => '', 'permissions' => ['tidak.ada']])->assertSessionHasErrors(['name', 'permissions.0']);

        $this->get("/admin/roles/{$supervisor->id}/edit")->assertInertia(fn (Assert $page) => $page->where('role.name', 'Supervisor')->where('role.system', false));
        $this->put("/admin/roles/{$supervisor->id}", ['name' => 'Supervisor Lapangan', 'permissions' => ['servis.kelola']])->assertRedirect('/admin/roles');
        $this->assertSame(['servis.kelola'], $supervisor->fresh()->permissions->pluck('name')->all());
        $this->assertSame('Supervisor Lapangan', $supervisor->fresh()->name);

        // Peran bawaan: hak aksesnya boleh diatur, namanya tidak.
        $this->put("/admin/roles/{$teknisi->id}", ['name' => 'Montir', 'permissions' => ['servis.kerjakan']])->assertRedirect('/admin/roles');
        $this->assertSame(Access::TEKNISI, $teknisi->fresh()->name);
        $this->delete("/admin/roles/{$teknisi->id}")->assertForbidden();

        // Peran yang masih dipakai tidak bisa dihapus; yang bebas bisa.
        User::factory()->create()->assignRole($supervisor->fresh());
        $this->delete("/admin/roles/{$supervisor->id}")->assertSessionHas('error');
        $this->assertNotNull(Role::find($supervisor->id));
        User::role('Supervisor Lapangan')->get()->each->removeRole('Supervisor Lapangan');
        $this->delete("/admin/roles/{$supervisor->id}")->assertRedirect('/admin/roles')->assertSessionHas('success');
        $this->assertNull(Role::find($supervisor->id));
    }

    // --- Log audit ---

    public function test_the_audit_log_filters_searches_and_shows_old_and_new_values(): void
    {
        $actor = $this->as(Access::DIREKTUR, 'audit.lihat');
        $target = User::factory()->create(['name' => 'Nama Lama', 'is_active' => true]);
        $target->update(['name' => 'Nama Baru']);
        $login = Activity::create(['log_name' => 'default', 'event' => 'login', 'description' => 'Masuk dari tes', 'causer_type' => 'user', 'causer_id' => $actor->id]);

        $log = Activity::where('subject_type', 'user')->where('subject_id', $target->id)->where('event', 'updated')->firstOrFail();
        $row = fn (Assert $page) => $page->component('admin/system/activity-log/index')->has('filterOptions.event')->has('filterOptions.causer_id');

        $this->get('/admin/activity-log')->assertOk()->assertInertia(fn (Assert $page) => $row($page)->where('table.data', function ($rows) use ($log, $actor) {
            $found = collect($rows)->firstWhere('id', $log->id);

            return $found['causer'] === $actor->name && $found['event_label'] === 'Diubah' && $found['subject'] === "Pengguna #{$log->subject_id}"
                && $found['subject_name'] === 'Nama Baru' && $found['changes'] === ['name: Nama Lama → Nama Baru'];
        }));

        $this->get('/admin/activity-log?filters[event]=login')->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1)->where('table.data.0.id', $login->id));
        $this->get('/admin/activity-log?filters[subject_type]=user&filters[event]=updated')->assertInertia(fn (Assert $page) => $page->where('table.data.0.id', $log->id));
        $this->get('/admin/activity-log?search='.urlencode('dari tes'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get('/admin/activity-log?search='.urlencode($actor->name))->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['causer'] === $actor->name)));

        $login->forceFill(['created_at' => '2020-01-15 10:00:00'])->save();
        $this->get('/admin/activity-log?filters[date_from]=2020-01-01&filters[date_to]=2020-01-31')->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get('/admin/activity-log?filters[date_from]=2021-01-01')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->doesntContain('id', $login->id)));
        $this->get('/admin/activity-log?sort=created_at&dir=asc')->assertInertia(fn (Assert $page) => $page->where('table.data.0.id', $login->id));
    }

    // --- Pengaturan situs ---

    /** @return array<string, mixed> */
    private function settingsPayload(array $override = []): array
    {
        return [...[
            'company_name' => 'PT KMS Baru', 'short_name' => 'KMS', 'founded_year' => 2007,
            'hero_title' => ['id' => 'Judul', 'en' => ''], 'hero_subtitle' => ['id' => 'Sub', 'en' => 'Sub EN'],
            'about_short' => ['id' => 'Ringkas', 'en' => ''], 'about' => ['id' => 'Panjang', 'en' => ''],
            'stats' => [['value' => '18+', 'label' => ['id' => 'Tahun', 'en' => 'Years']]],
            'email' => 'kms@example.test', 'phone' => '+62 21', 'whatsapp' => '6281200000000', 'office_hours' => 'Senin–Jumat',
            'address' => 'Jl. Contoh 1', 'maps_query' => 'PT KMS', 'maps_url' => '',
            'extra_offices' => [['name' => 'Workshop', 'hours' => '', 'address' => 'Jl. Bengkel 2', 'maps_query' => 'KMS Workshop', 'maps_url' => '']],
            'social' => ['instagram' => 'https://instagram.com/kms', 'facebook' => ''],
            'seo' => ['home' => ['id' => ['title' => 'Beranda KMS', 'description' => ''], 'en' => ['title' => '', 'description' => '']]],
        ], ...$override];
    }

    public function test_the_settings_screen_loads_every_field_with_defaults(): void
    {
        $this->as(Access::ADMIN_SISTEM);
        Setting::put(['company_name' => 'PT Lama', 'hero_title' => 'Teks lama biasa', 'extra_offices' => [['name' => 'Cabang', 'address' => 'Bogor']], 'unknown_key' => 'tetap']);

        $this->get('/admin/site-settings')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/system/site-settings/form')
            ->where('settings.company_name', 'PT Lama')
            ->where('settings.hero_title', ['id' => 'Teks lama biasa', 'en' => ''])
            ->where('settings.extra_offices.0', ['name' => 'Cabang', 'hours' => '', 'address' => 'Bogor', 'maps_query' => '', 'maps_url' => ''])
            ->where('settings.social.shopee', '')
            ->where('settings.seo.contact.id', ['title' => '', 'description' => ''])
            ->where('images.logo', null)->has('seoPages', 8)->has('socialLabels', 6)->has('urls.update'));
    }

    public function test_site_settings_are_saved_and_reach_the_public_site(): void
    {
        $this->as(Access::ADMIN_SISTEM);
        Setting::put(['company_name' => 'PT Lama', 'kunci_lain' => 'dipertahankan']);

        $this->put('/admin/site-settings', $this->settingsPayload())->assertRedirect()->assertSessionHas('success');

        $saved = Setting::get();
        $this->assertSame('PT KMS Baru', $saved['company_name']);
        $this->assertSame('dipertahankan', $saved['kunci_lain'], 'kunci yang tidak ada di formulir tidak hilang');
        $this->assertEquals(['id' => 'Judul', 'en' => null], $saved['hero_title']);
        $this->assertEquals([['value' => '18+', 'label' => ['id' => 'Tahun', 'en' => 'Years']]], $saved['stats']);
        $this->assertSame('KMS Workshop', $saved['extra_offices'][0]['maps_query']);
        $this->assertSame(['id' => ['title' => 'Beranda KMS']], $saved['seo']['home'], 'judul/deskripsi SEO kosong dibuang');
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.name', 'PT KMS Baru'));
        $this->get('/kontak')->assertInertia(fn (Assert $page) => $page->where('site.extra_offices.0.name', 'Workshop')->where('site.social', ['instagram' => 'https://instagram.com/kms']));

        // Daftar yang dikosongkan tidak ikut terkirim dari form multipart: tetap berarti dikosongkan.
        $this->put('/admin/site-settings', $this->settingsPayload(['stats' => null, 'extra_offices' => null]))->assertSessionHas('success');
        $this->assertSame([], Setting::get()['stats']);
        $this->assertSame([], Setting::get()['extra_offices']);
        $this->assertSame(Setting::get()['company_name'], 'PT KMS Baru');
    }

    public function test_site_settings_are_validated(): void
    {
        $this->as(Access::DIREKTUR);
        $five = array_fill(0, 5, ['value' => '1', 'label' => ['id' => 'x', 'en' => '']]);

        $this->put('/admin/site-settings', $this->settingsPayload([
            'company_name' => '', 'email' => 'bukan-email', 'whatsapp' => '0812', 'founded_year' => 1800, 'hero_title' => ['id' => '', 'en' => ''],
            'maps_url' => 'javascript:alert(1)', 'stats' => $five, 'extra_offices' => [['name' => '', 'maps_url' => 'ftp://x']],
            'social' => ['instagram' => 'bukan-url'], 'seo' => ['home' => ['id' => ['title' => str_repeat('x', 71), 'description' => str_repeat('x', 161)]]],
        ]))->assertSessionHasErrors(['company_name', 'email', 'whatsapp', 'founded_year', 'hero_title.id', 'maps_url', 'stats', 'extra_offices.0.name', 'extra_offices.0.maps_url', 'social.instagram', 'seo.home.id.title', 'seo.home.id.description']);
    }

    public function test_site_images_are_uploaded_validated_replaced_and_removed(): void
    {
        Storage::fake('public');
        $this->as(Access::DIREKTUR);

        $this->post('/admin/site-settings', [...$this->settingsPayload(), '_method' => 'put', 'logo' => UploadedFile::fake()->image('logo.png', 80, 80), 'hero_image' => UploadedFile::fake()->image('hero.jpg', 200, 100)])->assertSessionHas('success');
        $logo = Setting::get()['logo'];
        Storage::disk('public')->assertExists([$logo, Setting::get()['hero_image']]);
        $this->assertStringStartsWith('settings/', $logo);
        $this->get('/admin/site-settings')->assertInertia(fn (Assert $page) => $page->where('images.logo', Storage::disk('public')->url($logo)));
        $this->get('/')->assertInertia(fn (Assert $page) => $page->where('site.logo', Storage::disk('public')->url($logo)));

        $this->put('/admin/site-settings', $this->settingsPayload(['logo' => UploadedFile::fake()->create('virus.exe', 10), 'og_image' => UploadedFile::fake()->image('big.png')->size(5000)]))->assertSessionHasErrors(['logo', 'og_image']);
        $this->assertSame($logo, Setting::get()['logo']);

        // Tanpa unggahan baru, berkas lama tetap; unggahan baru menggantikan dan menghapus yang lama.
        $this->put('/admin/site-settings', $this->settingsPayload())->assertSessionHas('success');
        $this->assertSame($logo, Setting::get()['logo']);
        $this->put('/admin/site-settings', $this->settingsPayload(['logo' => UploadedFile::fake()->image('baru.png')]));
        Storage::disk('public')->assertMissing($logo);
        $this->assertNotSame($logo, Setting::get()['logo']);

        $hero = Setting::get()['hero_image'];
        $this->put('/admin/site-settings', $this->settingsPayload(['remove_hero_image' => true]));
        Storage::disk('public')->assertMissing($hero);
        $this->assertArrayNotHasKey('hero_image', Setting::get());
    }
}
