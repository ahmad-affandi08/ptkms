<?php

namespace Tests\Feature;

use App\Filament\Resources\PartnerLocationResource\Pages\ManagePartnerLocations;
use App\Filament\Widgets\PartnerMap;
use App\Models\PartnerLocation;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class PartnerMapTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    public function test_only_admins_manage_partner_hospitals(): void
    {
        foreach ([User::ROLE_ADMIN, User::ROLE_SERVICE_ADMIN] as $role) {
            $this->actingAs($this->user($role))->get('/admin/partner-locations')->assertOk();
        }
        foreach ([User::ROLE_TECHNICIAN, User::ROLE_EDITOR, User::ROLE_FINANCE_MAKER] as $role) {
            $this->actingAs($this->user($role))->get('/admin/partner-locations')->assertForbidden();
        }
    }

    public function test_adding_a_hospital_fills_the_province_name_from_the_code_and_rejects_duplicates(): void
    {
        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));

        Livewire::test(ManagePartnerLocations::class)
            ->callAction('create', ['province_code' => '35', 'hospital_name' => 'RS Soetomo', 'address' => 'Jl. Mayjen Prof. Dr. Moestopo 6-8', 'maintenance_count' => 4])
            ->assertHasNoActionErrors();
        $this->assertSame('Jawa Timur', PartnerLocation::firstOrFail()->province_name);

        Livewire::test(ManagePartnerLocations::class)
            ->callAction('create', ['province_code' => '35', 'hospital_name' => 'RS Soetomo', 'address' => 'x', 'maintenance_count' => 1])
            ->assertHasActionErrors(['hospital_name']);
        $this->assertSame(1, PartnerLocation::count());
    }

    public function test_map_widget_counts_hospitals_per_province_and_lists_provinces_without_a_shape(): void
    {
        foreach ([['18', 'RS A'], ['18', 'RS B'], ['35', 'RS C'], ['65', 'RS Utara']] as [$code, $name]) {
            PartnerLocation::create(['province_code' => $code, 'province_name' => '', 'hospital_name' => $name, 'address' => 'Jl. Uji', 'maintenance_count' => 2]);
        }
        $this->actingAs($this->user(User::ROLE_SERVICE_ADMIN));

        $this->assertTrue(PartnerMap::canView());
        Livewire::test(PartnerMap::class)
            ->assertSee('4 rumah sakit di 3 provinsi')
            ->assertSee('Lampung')->assertSee('Kalimantan Utara')->assertSee('tidak ada bentuk di peta')
            ->assertViewHas('shapes', fn (array $shapes) => count($shapes) === 32 && collect($shapes)->every(fn ($s) => $s['path'] !== ''))
            ->assertViewHas('provinces', fn (array $p) => collect($p)->firstWhere('code', '18')['count'] === 2);

        $this->actingAs($this->user(User::ROLE_TECHNICIAN));
        $this->assertFalse(PartnerMap::canView());
    }

    public function test_province_list_covers_the_current_38_provinces(): void
    {
        $this->assertCount(38, Provinces::ALL);
        $this->assertSame('Jawa Tengah', Provinces::name('33'));
        $this->assertNull(Provinces::name('00'));
    }
}
