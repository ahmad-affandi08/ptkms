<?php

namespace Tests\Feature;

use App\Domain\Mobile\Support\Shell;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class MobileProspekTest extends TestCase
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

    public function test_the_prospect_menu_follows_the_job_not_every_permission(): void
    {
        $keys = fn (User $u) => collect(Shell::tabs($u))->pluck('key')->all();

        $this->assertSame(['home', 'prospek', 'saya'], $keys($this->user(Access::SALES)));
        $this->assertSame(['home', 'persetujuan', 'prospek', 'saya'], $keys($this->user(Access::DIREKTUR)));
        $this->assertNotContains('prospek', $keys($this->user(Access::KEUANGAN)));
        $this->assertNotContains('prospek', $keys($this->user(Access::TEKNISI)));
        $this->actingAs($this->user(Access::TEKNISI))->get(route('admin.mobile.prospek.index'))->assertForbidden();

        // Direktur yang juga diberi peran Teknisi tetap mendapat Servis.
        $both = $this->user(Access::DIREKTUR);
        $both->assignRole(Access::TEKNISI);
        $this->assertContains('servis', $keys($both));
    }

    public function test_sales_adds_a_prospect_with_a_new_customer_and_records_a_visit(): void
    {
        $sales = $this->user(Access::SALES);
        $this->actingAs($sales)->post(route('admin.mobile.prospek.store'), ['new_customer' => true, 'customer_name' => 'RS Sehat Sentosa', 'customer_type' => 'hospital', 'title' => '2 ventilator', 'amount' => '350000000'])->assertSessionHasNoErrors();

        $o = Opportunity::sole();
        $this->assertSame([$sales->id, $sales->id, 'lead', 350000000.0], [$o->owner_id, $o->customer->owner_id, $o->stage, $o->amount]);

        $this->post(route('admin.mobile.prospek.activity', $o->id), ['customer_id' => $o->customer_id, 'happened_at' => now()->format('Y-m-d H:i:00'), 'type' => 'visit', 'summary' => 'Bertemu bagian pengadaan'])->assertSessionHasNoErrors();
        $this->assertSame($o->id, CrmActivity::sole()->opportunity_id);

        $this->get(route('admin.mobile.prospek.show', $o->id))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/prospek/show')->has('activities', 1)->where('opportunity.customer', 'RS Sehat Sentosa')->whereNot('stage_url', null));
        $this->get(route('admin.mobile.prospek.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('items', 1)->where('funnel.0.count', 1));

        // Nama yang sama tidak bisa didata dua kali, dan sales lain tidak melihat prospek ini.
        $other = $this->user(Access::SALES);
        $this->actingAs($other)->post(route('admin.mobile.prospek.store'), ['new_customer' => true, 'customer_name' => 'rs. sehat sentosa', 'customer_type' => 'hospital', 'title' => 'Monitor'])->assertSessionHasErrors('customer_name');
        $this->post(route('admin.mobile.prospek.store'), ['customer_id' => $o->customer_id, 'title' => 'Monitor'])->assertSessionHasErrors('customer_id');
        $this->get(route('admin.mobile.prospek.show', $o->id))->assertNotFound();
        $this->assertSame(1, Customer::count());
        $this->assertSame(1, Opportunity::count());
    }
}
