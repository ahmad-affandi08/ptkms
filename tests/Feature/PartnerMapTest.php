<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\PartnerLocation;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Aturan data mitra rumah sakit dan peta (layar CRUD-nya diuji lebih lengkap di FieldServiceScreensTest). */
class PartnerMapTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(FieldServiceServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    public function test_only_admins_manage_partner_hospitals(): void
    {
        foreach (['admin', 'service_admin'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/partner-locations')->assertOk();
        }
        foreach (['technician', 'editor', 'finance_maker'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/partner-locations')->assertForbidden();
        }
    }

    public function test_the_province_name_always_follows_its_code(): void
    {
        $location = PartnerLocation::create(['province_code' => '35', 'province_name' => 'Ejaan Lain', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. A', 'maintenance_count' => 4]);

        $this->assertSame('Jawa Timur', $location->province_name);
    }

    public function test_map_counts_hospitals_per_province_and_lists_provinces_without_a_shape(): void
    {
        foreach ([['18', 'RS A'], ['18', 'RS B'], ['35', 'RS C'], ['65', 'RS Utara']] as [$code, $name]) {
            PartnerLocation::create(['province_code' => $code, 'province_name' => '', 'hospital_name' => $name, 'address' => 'Jl. Uji', 'maintenance_count' => 2]);
        }

        $this->actingAs($this->user('service_admin'))->get('/admin/partner-locations')->assertInertia(fn (Assert $p) => $p
            ->where('map.totals', ['hospitals' => 4, 'provinces' => 3, 'maintenance' => 8])
            ->has('map.shapes', 32)
            ->where('map.provinces', function ($rows) {
                $rows = $rows->toArray();

                return in_array('Lampung', array_column($rows, 'name'), true) && in_array('Kalimantan Utara', array_column($rows, 'name'), true)
                    && array_column($rows, 'shape', 'code')['65'] === false && array_column($rows, 'count', 'code')['18'] === 2;
            }));
    }

    public function test_province_list_covers_the_current_38_provinces(): void
    {
        $this->assertCount(38, Provinces::ALL);
        $this->assertSame('Jawa Tengah', Provinces::name('33'));
        $this->assertNull(Provinces::name('00'));
    }
}
