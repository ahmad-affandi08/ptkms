<?php

namespace Tests\Feature;

use App\Domain\FieldService\Models\PartnerLocation;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Sales\Models\Customer;
use App\Domain\Site\Models\Project;
use App\Domain\Site\Models\Testimonial;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Laporan servis, peta mitra RS, proyek, dan testimoni menaut ke Pelanggan. */
class CustomerLinksTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_name_matching_exactly_one_customer_links_automatically_and_ambiguous_names_do_not(): void
    {
        $maju = Customer::create(['name' => 'RS Maju']);
        Customer::create(['name' => 'Klinik Sehat']);
        Customer::create(['name' => 'RS Sehat']); // kunci nama sama dengan "Klinik Sehat" → ambigu

        $this->assertSame($maju->id, ServiceReport::factory()->create(['customer_name' => 'rs. maju'])->customer_id);
        $this->assertNull(ServiceReport::factory()->create(['customer_name' => 'RS Sehat'])->customer_id);
        $this->assertNull(ServiceReport::factory()->create(['customer_name' => 'RS Tidak Dikenal'])->customer_id);
        $this->assertSame($maju->id, Testimonial::create(['name' => 'dr. A', 'institution' => 'RS Maju', 'quote' => ['id' => 'Bagus']])->customer_id);
    }

    public function test_a_linked_customer_fills_a_blank_name_and_service_history_adds_to_the_map_count(): void
    {
        $maju = Customer::create(['name' => 'RS Maju']);
        $location = PartnerLocation::create(['province_code' => '18', 'province_name' => '', 'hospital_name' => 'RS Maju', 'address' => 'Jl. Uji', 'maintenance_count' => 2]);
        $this->assertSame($maju->id, $location->customer_id);

        foreach (['done', 'done', 'done', 'open'] as $status) {
            ServiceReport::factory()->create(['customer_name' => 'RS Maju', 'status' => $status]);
        }
        ServiceReport::factory()->create(['customer_name' => 'RS Lain', 'status' => 'done']);

        $this->actingAs($this->userWith('service_admin'))->get('/admin/partner-locations')->assertInertia(fn (Assert $p) => $p
            ->where('table.data.0.maintenance_count', 2)->where('table.data.0.recorded', 3)->where('table.data.0.customer', 'RS Maju')
            ->where('map.totals.maintenance', 5)->where('map.provinces.0.hospitals.0.maintenance', 5));

        $project = Project::create(['title' => ['id' => 'Instalasi ICU'], 'customer_id' => $maju->id]);
        $this->assertSame('RS Maju', $project->client);
    }

    public function test_customer_pickers_are_offered_and_accepted_only_with_customer_access(): void
    {
        $maju = Customer::create(['name' => 'RS Maju']);
        $payload = ['title' => ['id' => 'Instalasi ICU'], 'customer_id' => $maju->id];

        // Pengelola konten tanpa akses pelanggan: pilihan disembunyikan dan penautan ditolak.
        $this->actingAs($this->userWith('editor'));
        $this->get('/admin/projects/create')->assertInertia(fn (Assert $p) => $p->where('options.customers', null));
        $this->post('/admin/projects', $payload)->assertSessionHasErrors('customer_id');

        // Dengan akses pelanggan: pilihan tersedia dan penautan berhasil.
        $this->actingAs($this->userWith('admin'));
        $this->get('/admin/projects/create')->assertInertia(fn (Assert $p) => $p->where('options.customers', [(string) $maju->id => 'RS Maju']));
        $this->post('/admin/projects', $payload)->assertSessionHasNoErrors();
        $this->assertSame($maju->id, Project::sole()->customer_id);
        $this->post('/admin/testimonials', ['name' => 'dr. A', 'quote' => ['id' => 'Bagus'], 'customer_id' => $maju->id])->assertSessionHasNoErrors();
        $this->assertSame('RS Maju', Testimonial::sole()->institution);
        $this->post('/admin/projects', ['title' => ['id' => 'X'], 'customer_id' => 999])->assertSessionHasErrors('customer_id');
    }
}
