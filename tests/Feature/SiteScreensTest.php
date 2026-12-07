<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\Models\Partner;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Site\Models\Certificate;
use App\Domain\Site\Models\Faq;
use App\Domain\Site\Models\GalleryItem;
use App\Domain\Site\Models\Inquiry;
use App\Domain\Site\Models\Post;
use App\Domain\Site\Models\Product;
use App\Domain\Site\Models\ProductCategory;
use App\Domain\Site\Models\Project;
use App\Domain\Site\Models\Service;
use App\Domain\Site\Models\Testimonial;
use App\Domain\Site\Notifications\NewInquiry;
use App\Domain\Site\SiteServiceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class SiteScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();

        // Provider belum didaftarkan di bootstrap/providers.php oleh koordinator: daftarkan di sini supaya rute termuat.
        $this->app->register(SiteServiceProvider::class);
        // Rute Sales dibuat agen lain; cukup ada namanya untuk pengalihan "Jadikan prospek".
        Route::has('admin.sales.opportunities.show') || Route::middleware('web')->get('admin/sales/opportunities/{opportunity}', fn () => 'ok')->name('admin.sales.opportunities.show');
        $this->app['router']->getRoutes()->refreshNameLookups();
        Storage::fake('public');
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru

        // Seeder mengisi konten contoh; tes ini memulai dari kosong (dibatalkan bersama transaksi tes).
        foreach ([Inquiry::class, Product::class, ProductCategory::class, Partner::class, Post::class, Project::class, Service::class, GalleryItem::class, Certificate::class, Faq::class, Testimonial::class] as $model) {
            $model::query()->delete();
        }
    }

    private function editor(): User
    {
        return $this->userWith('editor');
    }

    private function inquiry(array $overrides = []): Inquiry
    {
        return Inquiry::create($overrides + [
            'name' => 'dr. Rina', 'institution' => 'RS Sehat', 'email' => 'rina@example.com', 'phone' => '0812 3456 7890',
            'topic' => 'quotation', 'message' => 'Mohon penawaran 2 unit patient monitor.',
        ]);
    }

    private function loc(string $id, string $en = ''): array
    {
        return ['id' => $id, 'en' => $en];
    }

    public function test_every_screen_opens_for_content_managers_and_is_closed_to_others(): void
    {
        $this->get('/admin/faqs')->assertRedirect('/admin/login');

        $screens = ['services', 'products', 'product-categories', 'projects', 'gallery-items', 'posts', 'certificates', 'faqs', 'testimonials', 'inquiries'];
        $this->actingAs($this->editor());
        foreach ($screens as $slug) {
            $this->get("/admin/{$slug}")->assertOk()->assertInertia(fn (Assert $p) => $p->component("admin/site/{$slug}/index")->has('table.data'));
            $slug === 'inquiries' || $this->get("/admin/{$slug}/create")->assertOk()->assertInertia(fn (Assert $p) => $p->component("admin/site/{$slug}/form")->where('record', null));
        }

        $this->actingAs($this->userWith('technician'));
        foreach ($screens as $slug) {
            $this->get("/admin/{$slug}")->assertForbidden();
        }
        $this->post('/admin/faqs', ['question' => $this->loc('x'), 'answer' => $this->loc('y')])->assertForbidden();
        $this->assertSame(0, Faq::count());
    }

    public function test_faq_lifecycle_with_both_languages_toggle_and_order(): void
    {
        $this->actingAs($this->editor());

        $this->post('/admin/faqs', ['question' => $this->loc('Apa itu IDAK?', 'What is IDAK?'), 'answer' => $this->loc('Izin distribusi.'), 'is_published' => true])
            ->assertRedirect('/admin/faqs')->assertSessionHas('success');
        $this->post('/admin/faqs', ['question' => $this->loc('Kedua'), 'answer' => $this->loc('b'), 'is_published' => false]);
        [$a, $b] = [Faq::orderBy('id')->first(), Faq::orderBy('id')->get()->last()];
        $this->assertEquals(['id' => 'Apa itu IDAK?', 'en' => 'What is IDAK?'], $a->question);
        $this->assertSame([1, 2], [$a->sort, $b->sort]);

        $this->post('/admin/faqs', ['question' => $this->loc('', 'Only English'), 'answer' => $this->loc('')])->assertSessionHasErrors(['question.id', 'answer.id']);

        $this->get("/admin/faqs/{$a->id}/edit")->assertInertia(fn (Assert $p) => $p->component('admin/site/faqs/form')->where('record.question.en', 'What is IDAK?')->has('urls.update'));
        $this->put("/admin/faqs/{$a->id}", ['question' => $this->loc('Baru', 'New'), 'answer' => $this->loc('a'), 'is_published' => false])->assertRedirect('/admin/faqs');
        $this->assertSame('Baru', $a->fresh()->question['id']);
        $this->assertFalse($a->fresh()->is_published);

        $this->patch("/admin/faqs/{$a->id}/toggle/is_published")->assertSessionHas('success');
        $this->assertTrue($a->fresh()->is_published);
        $this->patch("/admin/faqs/{$a->id}/toggle/sort")->assertNotFound();

        $this->post("/admin/faqs/{$b->id}/move", ['direction' => 'up'])->assertRedirect();
        $this->assertSame([1, 2], [$b->fresh()->sort, $a->fresh()->sort]);
        $this->post("/admin/faqs/{$b->id}/move", ['direction' => 'sideways'])->assertSessionHasErrors('direction');
        $this->get('/admin/faqs')->assertInertia(fn (Assert $p) => $p->where('table.data.0.id', $b->id)->where('table.data.0.question', 'Kedua'));
        $this->get('/admin/faqs?search=Baru')->assertInertia(fn (Assert $p) => $p->has('table.data', 1));

        $this->delete("/admin/faqs/{$a->id}")->assertRedirect('/admin/faqs');
        $this->assertSame(1, Faq::count());
    }

    public function test_testimonial_category_and_certificate_crud(): void
    {
        $this->actingAs($this->editor());

        $this->post('/admin/testimonials', ['name' => 'dr. Budi', 'institution' => 'RS Bunda', 'quote' => $this->loc('Pelayanan cepat.'), 'is_published' => true])->assertRedirect('/admin/testimonials');
        $this->post('/admin/testimonials', ['name' => '', 'quote' => $this->loc('')])->assertSessionHasErrors(['name', 'quote.id']);
        $testimonial = Testimonial::sole();
        $this->put("/admin/testimonials/{$testimonial->id}", ['name' => 'dr. Budi S.', 'quote' => $this->loc('Mantap.', 'Great.')]);
        $this->assertSame('dr. Budi S.', $testimonial->fresh()->name);

        $this->post('/admin/product-categories', ['name' => $this->loc('Radiologi', 'Radiology')])->assertRedirect('/admin/product-categories');
        $category = ProductCategory::sole();
        $this->assertSame('radiologi', $category->slug);
        Product::create(['name' => 'USG', 'product_category_id' => $category->id]);
        $this->get('/admin/product-categories')->assertInertia(fn (Assert $p) => $p->where('table.data.0.products_count', 1));

        $this->post('/admin/certificates', [
            'title' => $this->loc('Izin Distribusi Alkes'), 'number' => 'IDAK-1', 'valid_until' => '2030-01-31', 'is_published' => true,
            'file' => UploadedFile::fake()->create('idak.pdf', 100, 'application/pdf'),
        ])->assertRedirect('/admin/certificates');
        $certificate = Certificate::sole();
        $this->assertSame('2030-01-31', $certificate->valid_until->toDateString());
        $this->assertCount(1, $certificate->getMedia('file'));
        $this->post('/admin/certificates', ['title' => $this->loc('X'), 'file' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')])->assertSessionHasErrors('file');

        $this->get("/admin/certificates/{$certificate->id}/edit")->assertInertia(fn (Assert $p) => $p->where('record.file_url', fn ($url) => str_contains($url, 'idak')));
        $this->post("/admin/certificates/{$certificate->id}", ['_method' => 'put', 'title' => $this->loc('Izin 2'), 'remove_file' => '1'])->assertRedirect('/admin/certificates');
        $this->assertCount(0, $certificate->fresh()->getMedia('file'));

        $this->delete("/admin/certificates/{$certificate->id}")->assertRedirect();
        $this->delete("/admin/testimonials/{$testimonial->id}")->assertRedirect();
        $this->delete("/admin/product-categories/{$category->id}")->assertRedirect();
        $this->assertSame(0, Certificate::count() + Testimonial::count() + ProductCategory::count());
    }

    public function test_gallery_requires_a_photo_and_a_new_photo_replaces_the_old_one(): void
    {
        $this->actingAs($this->editor());

        $this->post('/admin/gallery-items', ['caption' => $this->loc('Pemasangan')])->assertSessionHasErrors('images');
        $this->post('/admin/gallery-items', ['caption' => $this->loc('Pemasangan'), 'images' => [UploadedFile::fake()->image('a.jpg')]])->assertRedirect('/admin/gallery-items');
        $item = GalleryItem::sole();
        $first = $item->getFirstMedia('images');

        $this->post("/admin/gallery-items/{$item->id}", ['_method' => 'put', 'caption' => $this->loc('Baru'), 'keep_images' => [$first->id]])->assertRedirect();
        $this->assertSame([$first->id], $item->fresh()->getMedia('images')->pluck('id')->all());

        $this->post("/admin/gallery-items/{$item->id}", ['_method' => 'put', 'caption' => $this->loc('Baru'), 'images' => [UploadedFile::fake()->image('b.jpg')], 'keep_images' => [$first->id]]);
        $media = $item->fresh()->getMedia('images');
        $this->assertCount(1, $media);
        $this->assertNotSame($first->id, $media->first()->id);

        $this->post("/admin/gallery-items/{$item->id}", ['_method' => 'put', 'caption' => $this->loc('Baru'), 'images' => [UploadedFile::fake()->create('evil.svg', 5, 'image/svg+xml')]])->assertSessionHasErrors('images.0');
    }

    public function test_service_photos_can_be_added_removed_and_reordered(): void
    {
        $this->actingAs($this->editor());

        $this->post('/admin/services', [
            'title' => $this->loc('Kalibrasi', 'Calibration'), 'body' => $this->loc('<p>Kalibrasi alat <strong>berkala</strong>.</p>'), 'is_published' => true,
            'images' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ])->assertRedirect('/admin/services');
        $service = Service::sole();
        $this->assertSame('kalibrasi', $service->slug);
        $this->assertSame('Kalibrasi alat berkala.', $service->excerpt['id']);
        [$one, $two] = $service->getMedia('images')->pluck('id')->all();

        $this->post("/admin/services/{$service->id}", ['_method' => 'put', 'title' => $this->loc('Kalibrasi'), 'keep_images' => [$two, $one]]);
        $this->assertSame([$two, $one], $service->fresh()->getMedia('images')->pluck('id')->all());

        $this->post("/admin/services/{$service->id}", ['_method' => 'put', 'title' => $this->loc('Kalibrasi'), 'keep_images' => [$two], 'images' => [UploadedFile::fake()->image('c.jpg')]]);
        $ids = $service->fresh()->getMedia('images')->pluck('id')->all();
        $this->assertCount(2, $ids);
        $this->assertSame($two, $ids[0]);
        $this->assertNotContains($one, $ids);

        // Id foto milik data lain diabaikan: tidak ikut diurutkan atau dihapus.
        $other = Project::create(['title' => ['id' => 'P']]);
        $file = UploadedFile::fake()->image('p.jpg');
        $foreign = $other->addMedia($file->getRealPath())->usingFileName('foto.jpg')->preservingOriginal()->toMediaCollection('images');
        $this->post("/admin/services/{$service->id}", ['_method' => 'put', 'title' => $this->loc('Kalibrasi'), 'keep_images' => [$foreign->id, ...$ids]]);
        $this->assertSame($ids, $service->fresh()->getMedia('images')->pluck('id')->all());
        $this->assertCount(1, $other->fresh()->getMedia('images'));

        $this->get("/admin/services/{$service->id}/edit")->assertInertia(fn (Assert $p) => $p->has('record.images', 2)->where('record.public_url', fn ($u) => str_ends_with($u, '/layanan/kalibrasi')));
    }

    public function test_project_and_post_forms(): void
    {
        $this->actingAs($this->editor());

        $this->post('/admin/projects', ['title' => $this->loc('RS Harapan'), 'client' => 'RS Harapan', 'year' => 1800])->assertSessionHasErrors('year');
        $this->post('/admin/projects', ['title' => $this->loc('RS Harapan'), 'client' => 'RS Harapan', 'year' => 2025, 'is_published' => true])->assertRedirect('/admin/projects');
        $this->assertSame(2025, Project::sole()->year);
        $this->get('/admin/projects?sort=year&dir=desc')->assertOk();

        $this->post('/admin/posts', [
            'title' => $this->loc('Cara Merawat Alat', 'Equipment Care'), 'body' => $this->loc('<p>Bersihkan alat setiap hari.</p>', '<p>Clean daily.</p>'),
            'published_at' => '2026-12-01 08:00:00', 'seo' => ['id' => ['title' => 'Merawat alat', 'description' => ''], 'en' => ['title' => '', 'description' => '']],
        ])->assertRedirect('/admin/posts');
        $post = Post::sole();
        $this->assertSame('cara-merawat-alat', $post->slug);
        $this->assertSame('Bersihkan alat setiap hari.', $post->excerpt['id']);
        $this->assertSame('Merawat alat', $post->seo['id']['title']);
        $this->assertSame('2026-12-01 08:00:00', $post->published_at->format('Y-m-d H:i:s'));

        $this->post('/admin/posts', ['title' => $this->loc('Draf'), 'body' => $this->loc('')])->assertSessionHasErrors('body.id');
        $this->post('/admin/posts', ['title' => $this->loc('Draf'), 'body' => $this->loc('<p>x</p>'), 'seo' => ['id' => ['title' => str_repeat('a', 71)]]])->assertSessionHasErrors('seo.id.title');
        $this->post('/admin/posts', ['title' => $this->loc('Draf'), 'body' => $this->loc('<p>x</p>'), 'published_at' => '']);
        $this->assertNull(Post::where('slug', 'draf')->sole()->published_at);

        $this->get('/admin/posts')->assertInertia(fn (Assert $p) => $p->has('table.data', 2));
        $this->put("/admin/posts/{$post->id}", ['title' => $this->loc('Judul Baru'), 'body' => $this->loc('<p>x</p>'), 'published_at' => '2026-12-01 08:00:00'])->assertRedirect('/admin/posts');
        $this->assertSame('cara-merawat-alat', $post->fresh()->slug);
        $this->post("/admin/posts/{$post->id}/move", ['direction' => 'up'])->assertNotFound();
    }

    public function test_product_form_validation_filters_and_toggles(): void
    {
        $this->actingAs($this->editor());
        $category = ProductCategory::create(['name' => $this->loc('Monitor')]);
        $brand = Partner::create(['type' => 'brand', 'name' => 'Mindray']);
        $client = Partner::create(['type' => 'client', 'name' => 'RS Sehat']);

        $this->post('/admin/products', ['type' => 'hack', 'name' => ''])->assertSessionHasErrors(['type', 'name']);
        $this->post('/admin/products', ['type' => 'device', 'name' => 'PM-9000', 'brand_id' => $client->id])->assertSessionHasErrors('brand_id');
        $this->post('/admin/products', ['type' => 'device', 'name' => 'PM-9000', 'specs' => [['label' => 'Daya', 'value' => '']]])->assertSessionHasErrors('specs.0.value');
        $this->post('/admin/products', ['type' => 'device', 'name' => 'PM-9000', 'demo_url' => 'bukan url'])->assertSessionHasErrors('demo_url');

        $this->post('/admin/products', [
            'type' => 'device', 'name' => 'PM-9000', 'model' => 'PM', 'akl_number' => 'AKL 123', 'product_category_id' => $category->id, 'brand_id' => $brand->id,
            'description' => $this->loc('<p>Monitor pasien.</p>'), 'specs' => [['label' => 'Daya', 'value' => '220V']], 'is_published' => true, 'is_featured' => false,
            'images' => [UploadedFile::fake()->image('pm.jpg')], 'tokopedia_url' => 'https://tokopedia.com/kms/pm',
        ])->assertRedirect('/admin/products');
        $this->post('/admin/products', ['type' => 'software', 'name' => 'PACS Cloud', 'demo_url' => 'https://demo.kmsidn.com'])->assertRedirect();

        $product = Product::where('name', 'PM-9000')->sole();
        $this->assertSame('pm-9000', $product->slug);
        $this->assertSame('Monitor pasien.', $product->excerpt['id']);
        $this->assertSame([['label' => 'Daya', 'value' => '220V']], $product->specs);
        $this->assertCount(1, $product->getMedia('images'));

        $this->get("/admin/products/{$product->id}/edit")->assertInertia(fn (Assert $p) => $p->where('record.specs.0.label', 'Daya')
            ->where('record.brand_id', (string) $brand->id)->has('options.brands', 1)->has('options.categories', 1));

        $this->get('/admin/products?filters[type]=software')->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.name', 'PACS Cloud'));
        $this->get("/admin/products?filters[brand_id]={$brand->id}")->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.brand', 'Mindray'));
        $this->get("/admin/products?filters[product_category_id]={$category->id}")->assertInertia(fn (Assert $p) => $p->has('table.data', 1));
        $this->get('/admin/products?search=AKL')->assertInertia(fn (Assert $p) => $p->has('table.data', 1));

        $this->patch("/admin/products/{$product->id}/toggle/is_featured")->assertRedirect();
        $this->assertTrue($product->fresh()->is_featured);

        // Menghapus semua spesifikasi lewat form mengosongkannya.
        $this->put("/admin/products/{$product->id}", ['type' => 'device', 'name' => 'PM-9000', 'keep_images' => []])->assertRedirect('/admin/products');
        $this->assertSame([], $product->fresh()->specs);
        $this->assertCount(0, $product->fresh()->getMedia('images'));
    }

    public function test_inquiry_inbox_view_status_and_delete(): void
    {
        $inquiry = $this->inquiry();
        $this->actingAs($this->editor());

        $this->get('/admin/inquiries')->assertInertia(fn (Assert $p) => $p->component('admin/site/inquiries/index')->has('table.data', 1)
            ->where('table.data.0.status', 'new')->where('table.data.0.wa_url', 'https://wa.me/6281234567890')->where('table.data.0.topic', 'Permintaan penawaran'));
        $this->get('/admin/inquiries?filters[status]=done')->assertInertia(fn (Assert $p) => $p->has('table.data', 0));
        $this->get('/admin/inquiries?search=rina')->assertInertia(fn (Assert $p) => $p->has('table.data', 1));

        $this->get("/admin/inquiries/{$inquiry->id}")->assertInertia(fn (Assert $p) => $p->component('admin/site/inquiries/show')
            ->where('inquiry.message', 'Mohon penawaran 2 unit patient monitor.')->where('can_lead', false)->has('urls.lead'));

        $this->put("/admin/inquiries/{$inquiry->id}", ['status' => 'bogus'])->assertSessionHasErrors('status');
        $this->put("/admin/inquiries/{$inquiry->id}", ['status' => 'in_progress', 'notes' => 'Sudah dihubungi', 'message' => 'diubah'])->assertSessionHas('success');
        $this->assertSame('in_progress', $inquiry->fresh()->status);
        $this->assertSame('Sudah dihubungi', $inquiry->fresh()->notes);
        $this->assertSame('Mohon penawaran 2 unit patient monitor.', $inquiry->fresh()->message);

        $this->post("/admin/inquiries/{$inquiry->id}/done")->assertSessionHas('success');
        $this->assertSame('done', $inquiry->fresh()->status);

        $this->delete("/admin/inquiries/{$inquiry->id}")->assertRedirect('/admin/inquiries');
        $this->assertSame(0, Inquiry::count());
    }

    public function test_turning_an_inquiry_into_a_lead_creates_customer_and_opportunity_once(): void
    {
        $inquiry = $this->inquiry();

        $this->actingAs($this->editor());
        $this->post("/admin/inquiries/{$inquiry->id}/lead")->assertForbidden();
        $this->assertSame(0, Opportunity::count());

        $user = $this->userWith('service_admin');
        $this->actingAs($user);
        $this->get("/admin/inquiries/{$inquiry->id}")->assertInertia(fn (Assert $p) => $p->where('can_lead', true));

        $response = $this->post("/admin/inquiries/{$inquiry->id}/lead");
        $opportunity = Opportunity::sole();
        $response->assertRedirect(route('admin.sales.opportunities.show', $opportunity))->assertSessionHas('success');
        $customer = Customer::sole();
        $this->assertSame(['RS Sehat', 'prospect', $user->id], [$customer->name, $customer->status, $customer->owner_id]);
        $this->assertSame('rina@example.com', $customer->contacts->sole()->email);
        $this->assertSame([$customer->id, 'website', $inquiry->id, $user->id], [$opportunity->customer_id, $opportunity->source, $opportunity->inquiry_id, $opportunity->owner_id]);
        $this->assertStringStartsWith('Permintaan penawaran: Mohon penawaran', $opportunity->title);
        $this->assertSame('in_progress', $inquiry->fresh()->status);

        // Dipanggil lagi: tidak menggandakan, langsung ke prospek yang ada.
        $this->post("/admin/inquiries/{$inquiry->id}/lead")->assertRedirect(route('admin.sales.opportunities.show', $opportunity));
        $this->assertSame(1, Opportunity::count());
        $this->get("/admin/inquiries/{$inquiry->id}")->assertInertia(fn (Assert $p) => $p->where('can_lead', false)->where('opportunity_url', route('admin.sales.opportunities.show', $opportunity)));
    }

    public function test_menu_badge_dashboard_card_and_notification_link(): void
    {
        $editor = $this->editor();
        $this->actingAs($editor)->get('/admin')->assertOk()->assertInertia(function (Assert $p) {
            $p->where('admin.nav', fn ($nav) => collect(collect($nav)->firstWhere('group', 'Konten')['items'])->firstWhere('label', 'Pesan Masuk')['badge'] === null);
        });

        $inquiry = $this->inquiry();
        $this->inquiry(['name' => 'Budi', 'status' => 'done']);

        $this->get('/admin')->assertInertia(function (Assert $p) {
            $p->where('admin.nav', function ($nav) {
                $groups = collect($nav)->keyBy('group');
                $konten = collect($groups['Konten']['items']);
                $inbox = $konten->firstWhere('label', 'Pesan Masuk');

                return $inbox['badge'] === 1 && $konten->pluck('label')->all() === ['Pesan Masuk', 'Layanan', 'Produk', 'Kategori Produk', 'Proyek', 'Galeri', 'Artikel'] && $groups->has('Perusahaan') && ! $groups->has('Inbox');
            })->where('sections', fn ($s) => collect($s)->firstWhere('title', 'Inbox')['cards'][0]['value'] === 1);
        });

        // Pengguna tanpa izin konten tidak melihat menu maupun kartu.
        $technician = $this->userWith('technician');
        $this->assertFalse(collect(Registry::nav($technician, Request::create('/admin')))->contains('group', 'Konten'));

        $mail = (new NewInquiry($inquiry))->toMail($editor);
        $this->assertSame(route('admin.site.inquiries.show', $inquiry), $mail->actionUrl);
        $this->assertSame(1, collect(Registry::stats($editor))->firstWhere('title', 'Inbox')['cards'][0]['value'] ?? null);
    }

    public function test_rich_text_is_sanitised_when_saved(): void
    {
        $this->actingAs($this->editor());
        $evil = '<p onclick="x()">Halo <strong>dunia</strong></p><script>alert(1)</script><a href="javascript:alert(1)">klik</a><img src=x onerror=alert(1)>';

        $this->post('/admin/posts', ['title' => $this->loc('Uji'), 'body' => $this->loc($evil, $evil)])->assertRedirect('/admin/posts');
        $post = Post::sole();

        foreach (['id', 'en'] as $locale) {
            $this->assertSame('<p>Halo <strong>dunia</strong></p>klik', $post->body[$locale]);
        }
    }
}
