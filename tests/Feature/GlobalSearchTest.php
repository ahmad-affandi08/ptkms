<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Inventory\Models\Item;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Pencarian data untuk palet Ctrl+K: hanya yang boleh dilihat pengguna, dengan batas data yang sama seperti daftarnya. */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    /** @return list<array<string, mixed>> */
    private function search(User $user, string $q): array
    {
        return $this->actingAs($user)->getJson(route('admin.search', ['q' => $q]))->assertOk()->json('results');
    }

    /** @param  list<array<string, mixed>>  $results @return list<string> */
    private function labels(array $results, string $group): array
    {
        return array_values(array_map(fn (array $r) => $r['label'], array_filter($results, fn (array $r) => $r['group'] === $group)));
    }

    public function test_customers_follow_the_ownership_rules_of_their_list(): void
    {
        $owner = $this->user(Access::SALES);
        $other = $this->user(Access::SALES);
        $finance = $this->user(Access::KEUANGAN);
        $mine = Customer::create(['name' => 'RS Harapan Sehat', 'owner_id' => $owner->id, 'status' => 'active', 'city' => 'Bandung']);
        Customer::create(['name' => 'RS Harapan Baru', 'owner_id' => $other->id, 'status' => 'active']);

        $this->assertSame(['RS Harapan Sehat'], $this->labels($this->search($owner, 'harapan sehat'), 'Pelanggan'));
        $this->assertSame(['RS Harapan Sehat'], $this->labels($this->search($owner, 'Harapan'), 'Pelanggan'), 'sales hanya melihat pelanggannya sendiri');
        $this->assertEqualsCanonicalizing(['RS Harapan Sehat', 'RS Harapan Baru'], $this->labels($this->search($finance, 'Harapan'), 'Pelanggan'));

        $hit = collect($this->search($owner, 'Harapan'))->firstWhere('group', 'Pelanggan');
        $this->assertSame(route('admin.sales.customers.show', $mine), $hit['url']);
        $this->assertSame('Bandung', $hit['description']);
    }

    public function test_every_word_must_match_and_wildcards_are_literal(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        Customer::create(['name' => 'RS Harapan Sehat', 'owner_id' => $finance->id, 'status' => 'active', 'city' => 'Bandung']);

        $this->assertSame(['RS Harapan Sehat'], $this->labels($this->search($finance, 'harapan bandung'), 'Pelanggan'));
        $this->assertSame([], $this->labels($this->search($finance, 'harapan jakarta'), 'Pelanggan'));
        $this->assertSame([], $this->search($finance, '%%'), '% bukan karakter pengganti');
    }

    public function test_a_term_under_two_letters_returns_nothing(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        Customer::create(['name' => 'Alfa', 'owner_id' => $finance->id, 'status' => 'active']);

        $this->assertSame([], $this->search($finance, 'a'));
        $this->assertSame([], $this->search($finance, ' '));
    }

    public function test_results_are_capped_per_kind(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        foreach (range(1, 8) as $i) {
            Customer::create(['name' => "Klinik Mawar $i", 'owner_id' => $finance->id, 'status' => 'active']);
        }

        $this->assertCount(5, $this->labels($this->search($finance, 'mawar'), 'Pelanggan'));
    }

    public function test_employees_suppliers_and_items_need_their_own_permissions(): void
    {
        Employee::factory()->create(['full_name' => 'Ani Wijaya', 'employee_no' => 'T-9001']);
        Supplier::create(['code' => 'SUP-1', 'name' => 'PT Medika Utama']);
        Item::create(['sku' => 'USG-9', 'name' => 'USG Portable', 'tracking' => 'none', 'sell_price' => 1]);

        $hr = $this->user(Access::SDM);
        $this->assertSame(['Ani Wijaya'], $this->labels($this->search($hr, 'Ani'), 'Karyawan'));
        $this->assertSame([], $this->labels($this->search($hr, 'Medika'), 'Pemasok'));

        $sales = $this->user(Access::SALES);
        $this->assertSame([], $this->labels($this->search($sales, 'Ani'), 'Karyawan'), 'sales tidak membuka data karyawan');
        $this->assertSame(['USG Portable'], $this->labels($this->search($sales, 'USG'), 'Barang'));

        $buyer = $this->user(Access::GUDANG);
        $this->assertSame([], $this->labels($this->search($buyer, 'Ani'), 'Karyawan'));
        $this->assertSame([], $this->search($this->user(Access::KARYAWAN), 'Ani'), 'karyawan biasa tidak mencari data apa pun');
    }

    public function test_guests_cannot_search(): void
    {
        $this->getJson(route('admin.search', ['q' => 'harapan']))->assertUnauthorized();
    }
}
