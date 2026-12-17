<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Account;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\SalesServiceProvider;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar domain Sales: props, izin, cakupan baris (404), validasi, dan aksi. */
class SalesScreensTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(SalesServiceProvider::class);
        // Rute ditambahkan setelah aplikasi menyala (koordinator yang mendaftarkan provider di bootstrap): segarkan indeks nama rute.
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->withoutVite();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function customer(User $owner, string $name = 'RS Harapan', array $attributes = []): Customer
    {
        return Customer::create(['name' => $name, 'owner_id' => $owner->id, 'status' => 'active', ...$attributes]);
    }

    private function quote(Customer $customer, User $owner, string $status = 'draft', float $discount = 0): Quotation
    {
        $quote = Quotation::create(['customer_id' => $customer->id, 'owner_id' => $owner->id, 'status' => $status]);
        $quote->lines()->create(['description' => 'Alat', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'discount_pct' => $discount, 'tax_rate' => 11]);

        return $quote->refresh();
    }

    /** @return array{SalesOrder, DeliveryOrder, Invoice} */
    private function shippedAndInvoiced(User $sales, User $finance): array
    {
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $order = $this->quote($this->customer($sales), $sales, 'accepted')->toOrder($sales, 'PO-1');
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $wh->id]);
        $delivery->lines()->create(['sales_order_line_id' => $order->lines()->first()->id, 'qty' => 1]);
        $delivery->ship($finance);

        return [$order->refresh(), $delivery->refresh(), Invoice::fromDelivery($delivery->refresh(), $finance)];
    }

    public function test_customers_are_created_edited_and_scoped_by_owner(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $admin = $this->user(Access::ADMIN_OPERASIONAL);
        $theirs = $this->customer($budi, 'Klinik Sehat');

        $this->actingAs($andi)->get(route('admin.sales.customers.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/customers/form')->where('options.owners', null)->where('canSeeCredit', false));
        $this->post(route('admin.sales.customers.store'), ['name' => 'RS Baru', 'type' => 'hospital', 'status' => 'prospect', 'payment_terms_days' => 45, 'credit_limit' => 999, 'owner_id' => $budi->id])
            ->assertSessionHasNoErrors();
        $mine = Customer::where('name', 'RS Baru')->firstOrFail();
        $this->assertSame([$andi->id, null], [$mine->owner_id, $mine->credit_limit], 'sales tidak bisa mengisi batas kredit atau memindahkan pemilik');

        $this->put(route('admin.sales.customers.update', $mine), ['name' => 'RS Baru Jaya', 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 30])->assertSessionHasNoErrors();
        $this->assertSame('RS Baru Jaya', $mine->fresh()->name);
        $this->put(route('admin.sales.customers.update', $mine), ['name' => 'Klinik Sehat', 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 30])->assertSessionHasErrors('name');
        $this->get(route('admin.sales.customers.edit', $theirs))->assertNotFound();
        $this->put(route('admin.sales.customers.update', $theirs), ['name' => 'X', 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 30])->assertNotFound();

        // Admin operasional melihat semuanya, boleh memilih pemilik dan (lewat izin lain) tidak melihat batas kredit.
        $this->actingAs($admin)->get(route('admin.sales.customers.edit', $theirs))->assertOk()->assertInertia(fn (Assert $page) => $page->has('options.owners'));
        $this->put(route('admin.sales.customers.update', $theirs), ['name' => 'Klinik Sehat', 'type' => 'clinic', 'status' => 'active', 'payment_terms_days' => 30, 'owner_id' => $andi->id])->assertSessionHasNoErrors();
        $this->assertSame($andi->id, $theirs->fresh()->owner_id);

        $this->actingAs($this->user(Access::TEKNISI))->get(route('admin.sales.customers.index'))->assertForbidden();
        $this->actingAs($this->user(Access::KEUANGAN))->post(route('admin.sales.customers.store'), ['name' => 'Z', 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 1])->assertForbidden();
    }

    public function test_customer_contacts_and_activities_are_managed_from_the_customer_page(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $customer = $this->customer($andi);

        $this->actingAs($andi)->post(route('admin.sales.customers.contacts.store', $customer), ['name' => 'dr. Rina', 'is_primary' => true])->assertSessionHas('success');
        $contact = $customer->contacts()->firstOrFail();
        $this->put(route('admin.sales.customers.contacts.update', [$customer, $contact]), ['name' => 'dr. Rina S.', 'phone' => '0812'])->assertSessionHas('success');
        $this->assertSame(['dr. Rina S.', false], [$contact->fresh()->name, $contact->fresh()->is_primary]);
        $this->post(route('admin.sales.customers.contacts.store', $customer), ['name' => ''])->assertSessionHasErrors('name');

        $this->post(route('admin.sales.customers.activities.store', $customer), ['type' => 'call', 'summary' => 'Tanya anggaran', 'next_follow_up' => today()->addDay()->toDateString()])->assertSessionHas('success');
        $activity = CrmActivity::firstOrFail();
        $this->assertSame([$andi->id, $customer->id], [$activity->user_id, $activity->customer_id]);

        $this->get(route('admin.sales.customers.show', $customer))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/customers/show')->has('contacts', 1)->has('activities', 1)->where('urls.contacts_store', route('admin.sales.customers.contacts.store', $customer)));

        $this->delete(route('admin.sales.customers.contacts.destroy', [$customer, $contact]))->assertSessionHas('success');
        $this->assertSame(0, $customer->contacts()->count());

        $this->actingAs($budi)->post(route('admin.sales.customers.contacts.store', $customer), ['name' => 'X'])->assertNotFound();
        $this->post(route('admin.sales.customers.activities.store', $customer), ['type' => 'call', 'summary' => 'X'])->assertNotFound();
        // Keuangan melihat semua pelanggan tetapi tidak berhak menulis.
        $this->actingAs($this->user(Access::KEUANGAN))->post(route('admin.sales.customers.contacts.store', $customer), ['name' => 'X'])->assertForbidden();
    }

    public function test_opportunities_are_listed_open_first_and_follow_the_row_scope(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $customer = $this->customer($andi);
        $open = Opportunity::create(['customer_id' => $customer->id, 'title' => 'Ventilator', 'owner_id' => $andi->id, 'amount' => 1000]);
        Opportunity::create(['customer_id' => $customer->id, 'title' => 'Lama', 'owner_id' => $andi->id, 'stage' => 'won']);
        $theirs = Opportunity::create(['customer_id' => $this->customer($budi, 'Klinik B')->id, 'title' => 'Punya Budi', 'owner_id' => $budi->id]);

        $this->actingAs($andi)->get(route('admin.sales.opportunities.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/opportunities/index')->has('table.data', 1)->where('table.data.0.title', 'Ventilator')->where('table.data.0.stage_url', route('admin.sales.opportunities.stage', $open)));
        $this->get(route('admin.sales.opportunities.index', ['filters' => ['open' => 'all']]))->assertInertia(fn (Assert $page) => $page->has('table.data', 2));
        $this->get(route('admin.sales.opportunities.show', $open))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/sales/opportunities/show'));
        $this->get(route('admin.sales.opportunities.show', $theirs))->assertNotFound();
        $this->post(route('admin.sales.opportunities.stage', $theirs), ['stage' => 'won'])->assertNotFound();

        $this->put(route('admin.sales.opportunities.update', $open), ['customer_id' => $customer->id, 'title' => 'Ventilator ICU', 'stage' => 'lost'])->assertSessionHasErrors('lost_reason');
        $this->put(route('admin.sales.opportunities.update', $open), ['customer_id' => $customer->id, 'title' => 'Ventilator ICU', 'stage' => 'negotiation', 'amount' => 2000])->assertSessionHasNoErrors();
        $this->assertSame(['Ventilator ICU', 'negotiation'], [$open->fresh()->title, $open->fresh()->stage]);
        // Pelanggan milik sales lain tidak bisa dipilih.
        $this->post(route('admin.sales.opportunities.store'), ['customer_id' => $theirs->customer_id, 'title' => 'X', 'stage' => 'lead'])->assertSessionHasErrors('customer_id');

        // Manajer tanpa penjualan.kelola hanya melihat; Direktur melihat semua.
        $viewer = $this->user('', 'penjualan.lihat-semua');
        $this->actingAs($viewer)->get(route('admin.sales.opportunities.show', $open))->assertOk();
        $this->get(route('admin.sales.opportunities.create'))->assertForbidden();
        $this->post(route('admin.sales.opportunities.stage', $open), ['stage' => 'won'])->assertForbidden();
    }

    public function test_follow_ups_can_be_logged_filtered_and_marked_done_by_their_owner(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $customer = $this->customer($andi);

        $this->actingAs($andi)->post(route('admin.sales.crm-activities.store'), ['customer_id' => $customer->id, 'type' => 'visit', 'happened_at' => now()->toDateTimeString(), 'summary' => 'Kunjungan', 'next_follow_up' => today()->toDateString()])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.sales.crm-activities.index'));
        $activity = CrmActivity::firstOrFail();
        $this->post(route('admin.sales.crm-activities.store'), ['customer_id' => $customer->id, 'type' => 'visit', 'happened_at' => now()->toDateTimeString(), 'summary' => 'Lampau', 'next_follow_up' => today()->subDay()->toDateString()])->assertSessionHasErrors('next_follow_up');
        $this->post(route('admin.sales.crm-activities.store'), ['customer_id' => $this->customer($budi, 'Klinik B')->id, 'type' => 'call', 'happened_at' => now()->toDateTimeString(), 'summary' => 'X'])->assertSessionHasErrors('customer_id');

        $this->get(route('admin.sales.crm-activities.index', ['filters' => ['due' => '1']]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/crm-activities/index')->has('table.data', 1)->where('table.data.0.done_url', route('admin.sales.crm-activities.done', $activity)));
        $this->actingAs($budi)->post(route('admin.sales.crm-activities.done', $activity))->assertNotFound();

        $this->actingAs($andi)->post(route('admin.sales.crm-activities.done', $activity))->assertSessionHas('success');
        $this->assertTrue($activity->fresh()->follow_up_done);
        $this->get(route('admin.sales.crm-activities.index', ['filters' => ['due' => '1']]))->assertInertia(fn (Assert $page) => $page->has('table.data', 0));
    }

    public function test_the_quotation_form_offers_what_the_live_summary_needs_and_hides_cost_from_sales(): void
    {
        $sales = $this->user(Access::SALES);
        $manager = $this->user(Access::MANAJER);
        $customer = $this->customer($sales);
        Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'sell_price' => 100, 'avg_cost' => 60, 'unit' => 'unit']);

        $this->actingAs($sales)->get(route('admin.sales.quotations.create', ['customer_id' => $customer->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/quotations/form')->where('defaults.customer_id', $customer->id)->where('options.items.0.cost', null)
            ->where('rules.discount_sales_max', fn ($v) => (float) $v === 5.0)->has('options.customers', 1));
        $this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.sales.quotations.create'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.sales.quotations.create'))->assertOk();
        $this->actingAs($this->user('', 'penjualan.kelola', 'harga-beli.lihat'))->get(route('admin.sales.quotations.create'))->assertInertia(fn (Assert $page) => $page->where('options.items.0.cost', fn ($v) => (float) $v === 60.0));
    }

    public function test_quotations_validate_lines_edit_only_while_draft_and_follow_the_row_scope(): void
    {
        $sales = $this->user(Access::SALES);
        $other = $this->user(Access::SALES);
        $customer = $this->customer($sales);
        $base = ['customer_id' => $customer->id, 'quote_date' => today()->toDateString(), 'valid_until' => today()->addDays(30)->toDateString()];

        $this->actingAs($sales)->post(route('admin.sales.quotations.store'), [...$base, 'lines' => []])->assertSessionHasErrors('lines');
        $this->post(route('admin.sales.quotations.store'), [...$base, 'lines' => [['description' => 'A', 'qty' => 0, 'unit' => 'unit', 'unit_price' => 10, 'discount_pct' => 120]]])->assertSessionHasErrors(['lines.0.qty', 'lines.0.discount_pct']);
        $this->post(route('admin.sales.quotations.store'), [...$base, 'valid_until' => today()->subDay()->toDateString(), 'lines' => [['description' => 'A', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 10]]])->assertSessionHasErrors('valid_until');
        $this->post(route('admin.sales.quotations.store'), [...$base, 'customer_id' => $this->customer($other, 'Klinik B')->id, 'lines' => [['description' => 'A', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 10]]])->assertSessionHasErrors('customer_id');

        $this->post(route('admin.sales.quotations.store'), [...$base, 'lines' => [['description' => 'A', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 1000, 'discount_pct' => 0, 'tax_rate' => 11]]])->assertSessionHasNoErrors();
        $quote = Quotation::firstOrFail();
        $this->assertSame(2220.0, $quote->total);

        $this->put(route('admin.sales.quotations.update', $quote), [...$base, 'lines' => [['description' => 'B', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 500, 'tax_rate' => 0], ['description' => 'C', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 500, 'tax_rate' => 0]]])->assertSessionHasNoErrors();
        $this->assertSame([1000.0, 2], [$quote->fresh()->total, $quote->lines()->count()]);
        $this->get(route('admin.sales.quotations.show', $quote))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/quotations/show')->has('lines', 2)->where('actions.submit', true)->where('actions.edit', true)->where('quotation.margin', null));

        $this->post(route('admin.sales.quotations.submit', $quote))->assertSessionHas('success');
        $this->get(route('admin.sales.quotations.edit', $quote))->assertForbidden();
        $this->put(route('admin.sales.quotations.update', $quote), [...$base, 'lines' => [['description' => 'B', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 500]]])->assertForbidden();
        $this->post(route('admin.sales.quotations.submit', $quote))->assertSessionHas('error');

        $this->actingAs($other)->get(route('admin.sales.quotations.show', $quote))->assertNotFound();
        $this->post(route('admin.sales.quotations.cancel', $quote))->assertNotFound();
        $this->actingAs($this->user(Access::TEKNISI))->post(route('admin.sales.quotations.cancel', $quote))->assertForbidden();
    }

    public function test_discount_approval_return_decline_duplicate_and_cancel(): void
    {
        $sales = $this->user(Access::SALES);
        $manager = $this->user(Access::MANAJER);
        $customer = $this->customer($sales);
        $quote = $this->quote($customer, $sales, 'draft', 8);

        $this->actingAs($sales)->post(route('admin.sales.quotations.submit', $quote))->assertSessionHas('success');
        $this->assertSame(['pending_approval', 'manager'], [$quote->fresh()->status, $quote->fresh()->approval_level]);
        $this->post(route('admin.sales.quotations.approve', $quote))->assertSessionHas('error');

        $this->actingAs($manager)->get(route('admin.sales.quotations.show', $quote))->assertOk()->assertInertia(fn (Assert $page) => $page->where('actions.decide', true)->where('actions.submit', false));
        $this->post(route('admin.sales.quotations.send-back', $quote), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.sales.quotations.send-back', $quote), ['note' => 'Turunkan diskon'])->assertSessionHas('success');
        $this->assertSame(['draft', 'Turunkan diskon'], [$quote->fresh()->status, $quote->fresh()->approval_note]);
        $this->assertSame('Penawaran dikembalikan', $sales->notifications()->latest()->first()->data['title']);

        $this->actingAs($sales)->post(route('admin.sales.quotations.submit', $quote));
        $this->actingAs($manager)->post(route('admin.sales.quotations.approve', $quote), ['note' => 'Boleh']);
        $this->actingAs($sales)->post(route('admin.sales.quotations.sent', $quote))->assertSessionHas('success');
        $this->post(route('admin.sales.quotations.decline', $quote), ['reason' => 'Terlalu mahal'])->assertSessionHas('success');
        $this->assertSame('rejected', $quote->fresh()->status);

        $this->post(route('admin.sales.quotations.duplicate', $quote))->assertRedirect();
        $copy = Quotation::whereKeyNot($quote->id)->firstOrFail();
        $this->assertSame(['draft', 1], [$copy->status, $copy->lines()->count()]);
        $this->post(route('admin.sales.quotations.cancel', $copy))->assertSessionHas('success');
        $this->assertSame('cancelled', $copy->fresh()->status);
    }

    public function test_accepting_a_quotation_makes_one_order_and_warns_about_the_credit_limit(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = $this->customer($sales, 'RS Harapan', ['credit_limit' => 500000]);
        $quote = $this->quote($customer, $sales, 'approved');

        $this->actingAs($sales)->post(route('admin.sales.quotations.accept', $quote), ['make_order' => true, 'po_no' => 'PO-9', 'po_date' => today()->toDateString()])->assertSessionHas('warning')->assertSessionHas('success');
        $order = SalesOrder::firstOrFail();
        $this->assertSame('PO-9', $order->customer_po_no);
        $this->assertStringContainsString('Batas kredit', session('warning'));

        $this->get(route('admin.sales.sales-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/sales-orders/show')->where('order.credit_warning', fn ($w) => str_contains((string) $w, 'Batas kredit'))->where('actions.cancel', true)->where('actions.deliver', false));

        // Tanpa pesanan: hanya status diterima.
        $second = $this->quote($customer, $sales, 'sent');
        $this->post(route('admin.sales.quotations.accept', $second), ['make_order' => false])->assertSessionHas('success');
        $this->assertSame([1, 'accepted'], [SalesOrder::count(), $second->fresh()->status]);
    }

    public function test_orders_follow_the_row_scope_can_be_edited_and_cancelled(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $keeper = $this->user(Access::GUDANG);
        $order = $this->quote($this->customer($andi), $andi, 'accepted')->toOrder($andi);

        $this->actingAs($andi)->get(route('admin.sales.sales-orders.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->has('table.data', 1));
        $this->put(route('admin.sales.sales-orders.update', $order), ['customer_po_no' => 'PO-5', 'delivery_address' => 'Jl. Sehat 1'])->assertSessionHas('success');
        $this->assertSame('PO-5', $order->fresh()->customer_po_no);

        $this->actingAs($budi)->get(route('admin.sales.sales-orders.index'))->assertInertia(fn (Assert $page) => $page->has('table.data', 0));
        $this->get(route('admin.sales.sales-orders.show', $order))->assertNotFound();
        $this->post(route('admin.sales.sales-orders.cancel', $order))->assertNotFound();

        // Gudang melihat semua pesanan karena ia mengirim, tetapi tidak boleh membatalkan.
        $this->actingAs($keeper)->get(route('admin.sales.sales-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('actions.deliver', true)->where('actions.cancel', false));
        $this->post(route('admin.sales.sales-orders.cancel', $order))->assertForbidden();

        $this->actingAs($andi)->post(route('admin.sales.sales-orders.cancel', $order))->assertSessionHas('success');
        $this->assertSame('cancelled', $order->fresh()->status);
        $this->put(route('admin.sales.sales-orders.update', $order), ['notes' => 'x'])->assertForbidden();
    }

    public function test_deliveries_are_planned_edited_while_draft_and_deleted(): void
    {
        $sales = $this->user(Access::SALES);
        $keeper = $this->user(Access::GUDANG);
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $order = $this->quote($this->customer($sales), $sales, 'accepted')->toOrder($sales);
        $line = $order->lines()->first();
        $payload = ['sales_order_id' => $order->id, 'warehouse_id' => $wh->id, 'delivery_date' => today()->toDateString(), 'carrier' => 'JNE', 'lines' => [['sales_order_line_id' => $line->id, 'qty' => 1]]];

        $this->actingAs($sales)->get(route('admin.sales.delivery-orders.create'))->assertForbidden();
        $this->post(route('admin.sales.delivery-orders.store'), $payload)->assertForbidden();

        $this->actingAs($keeper)->post(route('admin.sales.delivery-orders.store'), [...$payload, 'lines' => [['sales_order_line_id' => 9999, 'qty' => 1]]])->assertSessionHasErrors('lines.0.sales_order_line_id');
        $this->post(route('admin.sales.delivery-orders.store'), $payload)->assertSessionHasNoErrors()->assertRedirect();
        $delivery = DeliveryOrder::firstOrFail();

        $this->get(route('admin.sales.delivery-orders.edit', $delivery))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/sales/delivery-orders/form')->where('delivery.carrier', 'JNE')->has('delivery.lines', 1));
        $this->put(route('admin.sales.delivery-orders.update', $delivery), [...$payload, 'carrier' => 'Kurir sendiri', 'sales_order_id' => 12345])->assertSessionHasNoErrors();
        $this->assertSame([$order->id, 'Kurir sendiri'], [$delivery->fresh()->sales_order_id, $delivery->fresh()->carrier], 'pesanan tidak bisa diganti');

        // Pengirim yang melebihi sisa pesanan ditolak model dan kembali sebagai galat, bukan 500.
        $delivery->lines()->update(['qty' => 5]);
        $this->post(route('admin.sales.delivery-orders.ship', $delivery))->assertSessionHas('error');
        $this->assertSame('draft', $delivery->fresh()->status);

        $this->get(route('admin.sales.delivery-orders.index', ['search' => $order->number]))->assertInertia(fn (Assert $page) => $page->has('table.data', 1)->where('table.data.0.ship_url', route('admin.sales.delivery-orders.ship', $delivery)));
        $this->delete(route('admin.sales.delivery-orders.destroy', $delivery))->assertRedirect(route('admin.sales.delivery-orders.index'));
        $this->assertSame(0, DeliveryOrder::count());
    }

    public function test_invoices_take_payments_to_a_chosen_account_tax_numbers_and_can_be_voided(): void
    {
        $sales = $this->user(Access::SALES);
        $finance = $this->user(Access::KEUANGAN);
        [, , $invoice] = $this->shippedAndInvoiced($sales, $finance);
        $bank = Account::usable()->where('is_bank', true)->firstOrFail();

        $this->actingAs($finance)->get(route('admin.sales.invoices.show', $invoice))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/invoices/show')->where('actions.pay', true)->where('actions.void', true)->where('invoice.outstanding', fn ($v) => (float) $v === 1110000.0)->has('accounts'));
        $this->get(route('admin.sales.invoices.index'))->assertInertia(fn (Assert $page) => $page->has('table.data', 1)->where('table.data.0.payment_status', 'unpaid'));

        $this->put(route('admin.sales.invoices.update', $invoice), ['tax_invoice_no' => '010.000-26.00000001'])->assertSessionHas('success');
        $this->assertSame('010.000-26.00000001', $invoice->fresh()->tax_invoice_no);

        $this->post(route('admin.sales.invoices.payments.store', $invoice), ['amount' => 5000000, 'paid_on' => today()->toDateString(), 'method' => 'transfer'])->assertSessionHas('error');
        $this->post(route('admin.sales.invoices.payments.store', $invoice), ['amount' => 100, 'paid_on' => today()->addDay()->toDateString(), 'method' => 'transfer'])->assertSessionHasErrors('paid_on');
        $this->post(route('admin.sales.invoices.payments.store', $invoice), ['amount' => 100, 'paid_on' => today()->toDateString(), 'method' => 'transfer', 'account_id' => 999999])->assertSessionHasErrors('account_id');
        $this->post(route('admin.sales.invoices.payments.store', $invoice), ['amount' => 110000, 'paid_on' => today()->toDateString(), 'method' => 'transfer', 'account_id' => $bank->id, 'reference' => 'TRF-1'])->assertSessionHas('success');
        $this->assertSame([110000.0, 'partial'], [$invoice->fresh()->paid_total, $invoice->fresh()->paymentStatus()]);
        $this->assertSame($bank->id, $invoice->payments()->first()->account_id);

        $this->post(route('admin.sales.invoices.void', $invoice), ['reason' => 'Salah'])->assertSessionHas('error');
        $this->get(route('admin.sales.invoices.index', ['filters' => ['view' => 'overdue']]))->assertInertia(fn (Assert $page) => $page->has('table.data', 0));

        // Sales pemilik pesanan boleh melihat fakturnya untuk menagih, tetapi tidak mengubahnya.
        $this->actingAs($sales)->get(route('admin.sales.invoices.index'))->assertForbidden();
        $this->actingAs($this->user('', 'penjualan.lihat-semua'))->put(route('admin.sales.invoices.update', $invoice), ['tax_invoice_no' => 'X'])->assertForbidden();
        $this->actingAs($this->user('', 'penjualan.lihat-tim'))->get(route('admin.sales.invoices.show', $invoice))->assertNotFound();
    }

    public function test_an_unpaid_invoice_can_be_voided_with_a_reason(): void
    {
        $sales = $this->user(Access::SALES);
        $finance = $this->user(Access::KEUANGAN);
        [$order, , $invoice] = $this->shippedAndInvoiced($sales, $finance);

        $this->actingAs($finance)->post(route('admin.sales.invoices.void', $invoice), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.sales.invoices.void', $invoice), ['reason' => 'Salah harga'])->assertSessionHas('success');
        $this->assertSame(['void', 0.0, 'Salah harga'], [$invoice->fresh()->status, $invoice->fresh()->outstanding(), $invoice->fresh()->void_reason]);
        $this->assertSame('delivered', $order->fresh()->status);
        $this->get(route('admin.sales.receivables-aging.index'))->assertInertia(fn (Assert $page) => $page->where('rows', []));
    }

    public function test_the_sales_rules_screen_validates_and_saves_for_those_with_the_permission(): void
    {
        $this->actingAs($this->user(Access::SALES))->get(route('admin.sales.settings.edit'))->assertForbidden();
        $this->put(route('admin.sales.settings.update'), [])->assertForbidden();

        $this->actingAs($this->user(Access::DIREKTUR))->get(route('admin.sales.settings.edit'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/settings/form')->where('settings.discount_sales_max', 5)->has('settings.terms'));
        $valid = ['discount_sales_max' => 7, 'discount_manager_max' => 12, 'ppn_rate' => 11, 'quote_valid_days' => 14, 'expiry_alert_days' => 60, 'terms' => 'Syarat', 'payment_info' => 'BCA 123'];
        $this->put(route('admin.sales.settings.update'), [...$valid, 'discount_manager_max' => 3])->assertSessionHasErrors('discount_manager_max');
        $this->put(route('admin.sales.settings.update'), $valid)->assertSessionHas('success');
        $this->assertSame(7, Setting::get('sales')['discount_sales_max']);
    }

    public function test_tax_invoice_numbers_come_from_the_configured_serial_range_without_gaps_or_reuse(): void
    {
        $sales = $this->user(Access::SALES);
        $finance = $this->user(Access::KEUANGAN);
        $director = $this->user(Access::DIREKTUR);
        [, , $first] = $this->shippedAndInvoiced($sales, $finance);
        $second = tap($first->replicate(['number', 'tax_invoice_no']))->save();
        $third = tap($first->replicate(['number', 'tax_invoice_no']))->save();
        $route = fn (Invoice $i) => route('admin.sales.invoices.tax-number', $i);
        $settings = ['discount_sales_max' => 5, 'discount_manager_max' => 10, 'ppn_rate' => 11, 'quote_valid_days' => 30, 'expiry_alert_days' => 90];
        $range = ['tax_serial_prefix' => '010.000-26.', 'tax_serial_start' => 101, 'tax_serial_end' => 102];

        // Rentang belum diatur: tombol tidak ada dan pengambilan ditolak.
        $this->actingAs($finance)->get(route('admin.sales.invoices.show', $first))->assertInertia(fn (Assert $page) => $page->where('actions.take_tax_no', false));
        $this->post($route($first))->assertSessionHas('error');

        // Validasi pengaturan: awalan, urutan, dan semuanya-atau-tidak-sama-sekali.
        $this->actingAs($director);
        $this->put(route('admin.sales.settings.update'), [...$settings, ...$range, 'tax_serial_prefix' => '010-26'])->assertSessionHasErrors('tax_serial_prefix');
        $this->put(route('admin.sales.settings.update'), [...$settings, ...$range, 'tax_serial_end' => 100])->assertSessionHasErrors('tax_serial_end');
        $this->put(route('admin.sales.settings.update'), [...$settings, 'tax_serial_prefix' => '010.000-26.'])->assertSessionHasErrors(['tax_serial_start', 'tax_serial_end']);
        $this->put(route('admin.sales.settings.update'), [...$settings, ...$range])->assertSessionHasNoErrors();
        $this->get(route('admin.sales.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('tax_serial.next', 101)->where('tax_serial.remaining', 2));

        // Hanya yang berhak mengelola faktur yang boleh mengambil nomor.
        $this->actingAs($this->user('', 'penjualan.lihat-semua'))->post($route($first))->assertForbidden();

        $this->actingAs($finance)->get(route('admin.sales.invoices.show', $first))->assertInertia(fn (Assert $page) => $page->where('actions.take_tax_no', true));
        $this->post($route($first))->assertSessionHas('success');
        $this->assertSame('010.000-26.00000101', $first->fresh()->tax_invoice_no);
        $this->post($route($first))->assertSessionHas('error'); // sudah bernomor
        $this->get(route('admin.sales.invoices.show', $first))->assertInertia(fn (Assert $page) => $page->where('actions.take_tax_no', false));

        // Faktur yang dibatalkan tetap memegang nomornya; penunjuk tidak mundur.
        $this->post(route('admin.sales.invoices.void', $first), ['reason' => 'Salah'])->assertSessionHas('success');
        $this->post($route($second))->assertSessionHas('success');
        $this->assertSame('010.000-26.00000102', $second->fresh()->tax_invoice_no);
        $this->assertSame('010.000-26.00000101', $first->fresh()->tax_invoice_no);

        // Habis.
        $this->post($route($third))->assertSessionHas('error', 'Nomor seri faktur pajak habis. Minta rentang baru ke KPP lalu isi di Aturan Penjualan.');
        $this->assertNull($third->fresh()->tax_invoice_no);

        // Memperpanjang nomor akhir melanjutkan, bukan mengulang; nomor ketikan manual dilewati dan tidak boleh kembar.
        $this->actingAs($director)->put(route('admin.sales.settings.update'), [...$settings, ...$range, 'tax_serial_end' => 110]);
        $this->assertSame(103, Setting::get('sales')['tax_serial_next']);
        $this->actingAs($finance)->put(route('admin.sales.invoices.update', $third), ['tax_invoice_no' => '010.000-26.00000102'])->assertSessionHasErrors('tax_invoice_no');
        $this->put(route('admin.sales.invoices.update', $third), ['tax_invoice_no' => '010.000-26.00000103'])->assertSessionHas('success');
        $this->put(route('admin.sales.invoices.update', $third), ['tax_invoice_no' => '010.000-26.00000103'])->assertSessionHas('success'); // diri sendiri boleh
        $fourth = tap($first->replicate(['number', 'tax_invoice_no']))->save();
        $this->post($route($fourth))->assertSessionHas('success');
        $this->assertSame('010.000-26.00000104', $fourth->fresh()->tax_invoice_no); // 103 sudah terpakai: dilewati

        // Rentang baru (awalan/nomor awal berubah) memulai dari nomor awal.
        $this->actingAs($director)->put(route('admin.sales.settings.update'), [...$settings, 'tax_serial_prefix' => '010.000-27.', 'tax_serial_start' => 1, 'tax_serial_end' => 5]);
        $this->assertSame(1, Setting::get('sales')['tax_serial_next']);
    }

    public function test_tax_invoice_numbers_are_not_assigned_to_invoices_without_ppn(): void
    {
        $sales = $this->user(Access::SALES);
        $finance = $this->user(Access::KEUANGAN);
        [, , $invoice] = $this->shippedAndInvoiced($sales, $finance);
        Setting::put(['tax_serial_prefix' => '010.000-26.', 'tax_serial_start' => 1, 'tax_serial_end' => 9], 'sales');
        $invoice->update(['tax_total' => 0]);

        $this->actingAs($finance)->get(route('admin.sales.invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page->where('actions.take_tax_no', false));
        $this->post(route('admin.sales.invoices.tax-number', $invoice))->assertSessionHas('error');
        $this->assertNull($invoice->fresh()->tax_invoice_no);
        $this->assertNull(Setting::get('sales')['tax_serial_next'] ?? null);
    }
}
