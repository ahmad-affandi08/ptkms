<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\Partner;
use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Models\Customer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Klien situs = pelanggan yang ditandai tampil; merek barang = pilihan dari master Merek. */
class ClientsAndBrandsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->withoutVite();
    }

    public function test_a_customer_marked_for_the_site_appears_as_a_client_with_its_logo(): void
    {
        $shown = Customer::create(['name' => 'RS Maju']);
        $hidden = Customer::create(['name' => 'RS Rahasia']);
        $this->actingAs($this->userWith('editor'));

        $this->put("/admin/customers/{$shown->id}/website", [
            'show_on_site' => true, 'site_url' => 'https://rsmaju.test', 'site_sort' => 2, 'logo' => UploadedFile::fake()->image('logo.png', 200, 100),
        ])->assertSessionHasNoErrors();

        $shown->refresh();
        $this->assertSame(['https://rsmaju.test', 2], [$shown->site_url, $shown->site_sort]);
        $this->assertCount(1, $shown->getMedia('images'));

        $this->get('/')->assertInertia(fn (Assert $p) => $p->has('clients', 1)->where('clients.0.name', 'RS Maju')->where('clients.0.url', 'https://rsmaju.test')->has('clients.0.logo'));
        $this->get('/tentang')->assertInertia(fn (Assert $p) => $p->has('clients', 1));

        $this->put("/admin/customers/{$shown->id}/website", ['show_on_site' => false, 'remove_logo' => true])->assertSessionHasNoErrors();
        $this->assertCount(0, $shown->fresh()->getMedia('images'));
        $this->get('/')->assertInertia(fn (Assert $p) => $p->has('clients', 0));
        $this->assertFalse($hidden->fresh()->show_on_site);
    }

    public function test_the_client_website_section_validates_and_needs_the_content_permission(): void
    {
        $customer = Customer::create(['name' => 'RS Maju']);

        $this->actingAs($this->userWith('technician'))->put("/admin/customers/{$customer->id}/website", ['show_on_site' => true])->assertForbidden();

        $this->actingAs($this->userWith('editor'))->put("/admin/customers/{$customer->id}/website", [
            'site_url' => 'bukan-url', 'logo' => UploadedFile::fake()->create('x.pdf', 10, 'application/pdf'),
        ])->assertSessionHasErrors(['site_url', 'logo']);

        $this->actingAs($this->userWith('admin'))->get("/admin/customers/{$customer->id}/edit")
            ->assertInertia(fn (Assert $p) => $p->where('website.show_on_site', false)->where('urls.website', fn ($u) => str_ends_with($u, "/customers/{$customer->id}/website")));
    }

    public function test_item_brand_comes_from_the_brand_master_on_the_form_and_the_public_page(): void
    {
        $brand = Partner::create(['type' => 'brand', 'name' => 'Mindray']);
        $item = Item::create(['sku' => 'PM-1', 'name' => 'Patient Monitor', 'brand_id' => $brand->id, 'is_published' => true]);

        $this->get('/produk/'.$item->slug)->assertInertia(fn (Assert $p) => $p->where('product.brand', 'Mindray'));
        $this->get('/produk?q=mindray')->assertInertia(fn (Assert $p) => $p->where('products.total', 1));

        $this->actingAs($this->userWith('admin'))->get("/admin/items/{$item->id}/edit")
            ->assertInertia(fn (Assert $p) => $p->where('item.brand_id', (string) $brand->id)->where('options.brands', [(string) $brand->id => 'Mindray']));
        $this->get('/admin/items?search=mindray')->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.description', 'Mindray'));

        // Hanya merek yang boleh dipilih, dan merek yang dihapus tidak menghapus barangnya.
        $this->put("/admin/items/{$item->id}", ['name' => 'Patient Monitor', 'sku' => 'PM-1', 'kind' => 'equipment', 'unit' => 'unit', 'tracking' => 'none', 'sell_price' => 0, 'min_stock' => 0, 'warranty_months' => 0, 'brand_id' => 999])
            ->assertSessionHasErrors('brand_id');
        $brand->delete();
        $this->assertNull($item->fresh()->brand_id);
    }
}
