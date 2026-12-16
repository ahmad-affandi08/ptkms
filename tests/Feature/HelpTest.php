<?php

namespace Tests\Feature;

use App\Domain\Help\Models\HelpArticle;
use App\Domain\Help\Models\HelpFeedback;
use App\Domain\Help\Support\HelpLibrary;
use App\Domain\Hr\Models\Employee;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Pusat Bantuan dan Panduan HP: isi awal, siapa melihat apa, tombol "?", penilaian, pengelolaan, dan nomor WhatsApp. */
class HelpTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role = Access::KARYAWAN, bool $employee = false): User
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);
        $employee && Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name]);

        return $user;
    }

    private function article(array $attributes = []): HelpArticle
    {
        return HelpArticle::create([
            'slug' => 'uji-'.uniqid(), 'title' => 'Artikel uji', 'category' => 'mulai', 'platform' => 'both', 'permissions' => [], 'steps' => ['Satu'], 'pages' => [], ...$attributes,
        ]);
    }

    public function test_the_warehouse_button_label_fix_rewrites_installed_articles_once(): void
    {
        $send = HelpArticle::where('slug', 'kirim-barang-di-hp')->firstOrFail();
        $send->update(['steps' => ['Baca peringatannya, lalu ketuk **Ya, kirim**.']]);
        $migration = require database_path('migrations/2026_12_31_091500_fix_gudang_help_button_labels.php');

        $migration->up();
        $migration->up();

        $this->assertSame(['Baca peringatannya, lalu ketuk **Ya, kirim [nomor surat jalan]**.'], $send->fresh()->steps);
        $this->assertContains('Ketuk **Posting**, lalu **Ya, posting [nomor penerimaan]**.', HelpArticle::where('slug', 'terima-barang-di-hp')->firstOrFail()->steps);
    }

    public function test_every_seeded_article_points_at_real_permissions_pages_and_categories(): void
    {
        $articles = HelpArticle::all();
        $this->assertGreaterThan(20, $articles->count());

        foreach ($articles as $a) {
            $this->assertArrayHasKey($a->category, HelpArticle::CATEGORIES, $a->slug);
            $this->assertArrayHasKey($a->platform, HelpArticle::PLATFORMS, $a->slug);
            $this->assertSame([], array_values(array_diff($a->permissions ?? [], Access::all())), "izin tidak dikenal di {$a->slug}");
            $this->assertNotEmpty($a->steps, $a->slug);
            foreach ($a->pages ?? [] as $page) {
                $path = resource_path('js/pages/'.$page);
                $this->assertTrue(is_dir($path) || is_file("$path.tsx"), "halaman {$page} di {$a->slug} tidak ada");
            }
        }
    }

    public function test_articles_follow_permissions_employee_status_and_platform(): void
    {
        $this->article(['slug' => 'khusus-gudang', 'permissions' => ['stok.kelola']]);
        $this->article(['slug' => 'khusus-karyawan', 'needs_employee' => true]);
        $this->article(['slug' => 'hanya-hp', 'platform' => 'mobile']);
        $this->article(['slug' => 'disembunyikan', 'is_published' => false]);
        $slugs = fn (User $u, ?string $p = null) => HelpLibrary::for($u, $p)->pluck('slug')->all();

        $plain = $this->user();
        $this->assertNotContains('khusus-gudang', $slugs($plain));
        $this->assertNotContains('khusus-karyawan', $slugs($plain));
        $this->assertNotContains('disembunyikan', $slugs($plain));

        $warehouse = $this->user(Access::GUDANG, employee: true);
        $this->assertContains('khusus-gudang', $slugs($warehouse));
        $this->assertContains('khusus-karyawan', $slugs($warehouse));
        $this->assertContains('hanya-hp', $slugs($warehouse, 'mobile'));
        $this->assertNotContains('hanya-hp', $slugs($warehouse, 'desktop'));
    }

    public function test_the_help_screens_open_and_hide_what_the_user_may_not_see(): void
    {
        $this->article(['slug' => 'rahasia-gudang', 'permissions' => ['stok.kelola']]);
        $user = $this->user(employee: true);
        $this->actingAs($user);

        $this->get(route('admin.help.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/help/index')->where('manage_url', null)->where('articles', fn ($a) => ! collect($a)->pluck('slug')->contains('rahasia-gudang'))
            ->has('news'));
        $this->get(route('admin.help.show', 'rahasia-gudang'))->assertNotFound();
        $this->get(route('admin.mobile.panduan.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/m/panduan/index')->where('has_clocked', false));
        $slug = HelpLibrary::for($user, 'mobile')->first()?->slug;
        $this->assertNotNull($slug);
        $this->get(route('admin.mobile.panduan.show', $slug))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/m/panduan/show')->where('article.slug', $slug));
        $this->get(route('admin.mobile.panduan.show', 'rahasia-gudang'))->assertNotFound();
        $this->get(route('admin.mobile.panduan.cek'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/m/panduan/cek')->where('max_accuracy', 200));
        $this->get(route('admin.help.manage.index'))->assertForbidden();
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['admin.help.index', 'admin.mobile.panduan.index', 'admin.mobile.panduan.cek'] as $name) {
            $this->get(route($name))->assertRedirect();
        }
    }

    public function test_the_question_mark_returns_only_articles_for_the_open_page(): void
    {
        HelpArticle::query()->delete();
        $this->article(['slug' => 'faktur', 'pages' => ['admin/sales/invoices']]);
        $this->article(['slug' => 'lain', 'pages' => ['admin/sales/invoicing']]);
        $this->actingAs($this->user(Access::KEUANGAN));

        $slugs = fn (string $page) => collect($this->getJson(route('admin.help.context', ['page' => $page]))->assertOk()->json('articles'))->pluck('slug')->all();

        $this->assertSame(['faktur'], $slugs('admin/sales/invoices/index'));
        $this->assertSame(['faktur'], $slugs('admin/sales/invoices'));
        $this->assertSame([], $slugs('admin/sales/invoices-lama/index'));
        $this->assertSame([], $slugs(''));
    }

    public function test_rating_is_kept_once_per_person_and_only_for_visible_articles(): void
    {
        $article = $this->article(['slug' => 'nilai']);
        $this->article(['slug' => 'tertutup', 'permissions' => ['stok.kelola']]);
        $user = $this->user();
        $this->actingAs($user);

        $this->post(route('admin.help.feedback', 'nilai'), ['helpful' => true])->assertRedirect();
        $this->post(route('admin.help.feedback', 'nilai'), ['helpful' => false])->assertRedirect();
        $this->assertSame(1, HelpFeedback::query()->where('help_article_id', $article->id)->count());
        $this->assertFalse(HelpFeedback::query()->firstOrFail()->helpful);
        $this->post(route('admin.help.feedback', 'tertutup'), ['helpful' => true])->assertNotFound();
        $this->post(route('admin.help.feedback', 'nilai'), [])->assertSessionHasErrors('helpful');
    }

    public function test_articles_are_written_from_the_back_office(): void
    {
        $this->actingAs($this->user(Access::SDM));
        $payload = ['title' => 'Cara uji', 'category' => 'sdm', 'platform' => 'both', 'permissions' => ['karyawan.lihat'], 'steps' => "Buka menu.\n\n  Klik **Simpan**.  ", 'pages' => 'admin/hr/employees', 'is_published' => true];

        $this->get(route('admin.help.manage.index'))->assertOk();
        $this->get(route('admin.help.manage.create'))->assertOk();
        $this->post(route('admin.help.manage.store'), $payload)->assertSessionHasNoErrors();
        $this->post(route('admin.help.manage.store'), $payload)->assertSessionHasNoErrors();
        $first = HelpArticle::query()->where('slug', 'cara-uji')->firstOrFail();
        $this->assertSame(['Buka menu.', 'Klik **Simpan**.'], $first->steps);
        $this->assertTrue(HelpArticle::query()->where('slug', 'cara-uji-2')->exists());

        $this->put(route('admin.help.manage.update', $first->id), [...$payload, 'title' => 'Judul baru'])->assertSessionHasNoErrors();
        $this->assertSame(['Judul baru', 'cara-uji'], [$first->refresh()->title, $first->slug], 'tautan lama tetap hidup');

        $this->post(route('admin.help.manage.store'), [...$payload, 'permissions' => ['tidak.ada'], 'steps' => '', 'pages' => 'http://lain'])
            ->assertSessionHasErrors(['permissions.0', 'steps', 'pages.0']);
        $this->delete(route('admin.help.manage.destroy', $first->id))->assertRedirect();
        $this->assertModelMissing($first);
    }

    public function test_the_whatsapp_number_is_normalised_and_falls_back_to_the_company_one(): void
    {
        Setting::put([...Setting::get(), 'whatsapp' => '+62 813-0000-1111']);
        $this->assertSame('6281300001111', HelpLibrary::whatsapp());

        $this->actingAs($this->user(Access::SDM))->put(route('admin.help.manage.settings'), ['whatsapp' => '0812 3456 7890'])->assertSessionHasNoErrors();
        $this->assertSame('6281234567890', HelpLibrary::whatsapp());
        $this->put(route('admin.help.manage.settings'), ['whatsapp' => 'abc'])->assertSessionHasErrors('whatsapp');
        $this->put(route('admin.help.manage.settings'), ['whatsapp' => ''])->assertSessionHasNoErrors();
        $this->assertSame('6281300001111', HelpLibrary::whatsapp());
    }
}
