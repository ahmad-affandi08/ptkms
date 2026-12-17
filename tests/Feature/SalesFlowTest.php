<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\SalesServiceProvider;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Alur penjualan lewat layar admin (HTTP + Inertia): pelanggan, penawaran, pesanan, surat jalan, faktur. */
class SalesFlowTest extends TestCase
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

    private function customer(User $owner, string $name = 'RS Harapan'): Customer
    {
        return Customer::create(['name' => $name, 'owner_id' => $owner->id, 'status' => 'active']);
    }

    public function test_a_sales_person_sees_only_their_own_customers_and_cannot_register_a_duplicate(): void
    {
        $andi = $this->user(Access::SALES);
        $budi = $this->user(Access::SALES);
        $admin = $this->user(Access::ADMIN_OPERASIONAL);
        $this->customer($andi, 'RS Harapan');
        $theirs = $this->customer($budi, 'Klinik Sehat');

        $this->actingAs($andi)->get(route('admin.sales.customers.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/customers/index')->has('table.data', 1)->where('table.data.0.name', 'RS Harapan'));
        $this->get(route('admin.sales.customers.show', $theirs))->assertNotFound();

        $this->post(route('admin.sales.customers.store'), ['name' => 'klinik  sehat', 'type' => 'clinic', 'status' => 'prospect', 'payment_terms_days' => 30])
            ->assertSessionHasErrors('name');
        $this->assertStringContainsString('atas nama '.$budi->name, session('errors')->first('name'));
        $this->assertSame(2, Customer::count());

        $this->actingAs($admin)->get(route('admin.sales.customers.index'))->assertInertia(fn (Assert $page) => $page->has('table.data', 2));
    }

    public function test_a_manager_sees_the_customers_of_the_sales_people_who_report_to_them(): void
    {
        $boss = $this->user(Access::MANAJER);
        $bossEmployee = Employee::factory()->create(['user_id' => $boss->id]);
        $andi = $this->user(Access::SALES);
        Employee::factory()->create(['user_id' => $andi->id, 'manager_id' => $bossEmployee->id]);
        $outsider = $this->user(Access::SALES);
        $team = $this->customer($andi, 'RS Tim');
        $other = $this->customer($outsider, 'RS Lain');

        $this->actingAs($boss);
        $this->assertSame([$boss->id, $andi->id], $boss->ownerIdsFor('pelanggan.lihat-semua'));
        $this->get(route('admin.sales.opportunities.index'))->assertOk();
        $this->get(route('admin.sales.customers.show', $team))->assertOk();
        $this->get(route('admin.sales.customers.show', $other))->assertNotFound();
        $this->get(route('admin.sales.customers.index'))->assertInertia(fn (Assert $page) => $page->has('table.data', 1)->where('table.data.0.name', 'RS Tim'));
    }

    public function test_the_quotation_form_totals_and_the_approval_flow_end_to_end(): void
    {
        $sales = $this->user(Access::SALES);
        $manager = $this->user(Access::MANAJER);
        $customer = $this->customer($sales);
        $item = Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'sell_price' => 100000000, 'avg_cost' => 80000000, 'unit' => 'unit']);

        $this->actingAs($sales)->post(route('admin.sales.quotations.store'), [
            'customer_id' => $customer->id, 'subject' => 'Pengadaan USG', 'quote_date' => today()->toDateString(), 'valid_until' => today()->addDays(30)->toDateString(),
            'lines' => [['item_id' => $item->id, 'description' => 'USG 4D', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 100000000, 'discount_pct' => 8, 'tax_rate' => 11]],
        ])->assertSessionHasNoErrors()->assertRedirect();

        $quote = Quotation::firstOrFail();
        $this->assertSame($sales->id, $quote->owner_id);
        $this->assertSame(184000000.0, $quote->total - $quote->tax_total, '2 x 100 jt dikurangi 8%');
        $this->assertSame(160000000.0, (float) $quote->lines()->first()->cost * 2, 'harga pokok diambil server dari barang');

        $this->post(route('admin.sales.quotations.submit', $quote))->assertSessionHas('success');
        $this->assertSame('pending_approval', $quote->fresh()->status);
        $this->assertCount(1, $manager->notifications, 'manajer diberi tahu');

        $this->actingAs($manager);
        $this->get(route('admin.sales.quotations.index'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('table.data.0.number', $quote->number));
        $this->post(route('admin.sales.quotations.approve', $quote), ['note' => 'Silakan'])->assertSessionHas('success');
        $this->assertSame('approved', $quote->fresh()->status);

        $this->actingAs($sales);
        $this->post(route('admin.sales.quotations.sent', $quote))->assertSessionHas('success');
        $this->post(route('admin.sales.quotations.accept', $quote), ['make_order' => true, 'po_no' => 'PO-77'])->assertSessionHas('success')->assertRedirect();

        $order = SalesOrder::firstOrFail();
        $this->assertSame(['PO-77', 'accepted'], [$order->customer_po_no, $quote->fresh()->status]);
    }

    /** @return array<string, mixed> */
    private function orderPayload(Customer $customer, array $line = [], array $extra = []): array
    {
        return [
            'customer_id' => $customer->id, 'order_date' => today()->toDateString(), 'customer_po_no' => 'PO-TLP-1',
            'lines' => [['description' => 'Probe USG', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 1000000, 'discount_pct' => 0, 'tax_rate' => 11, ...$line]],
            ...$extra,
        ];
    }

    public function test_a_direct_order_has_no_quotation_and_still_ships_and_invoices(): void
    {
        $sales = $this->user(Access::SALES);
        $keeper = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $customer = $this->customer($sales);
        $customer->update(['address' => 'Jl. Merdeka 1']);
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $item = Item::create(['sku' => 'PRB-1', 'name' => 'Probe', 'sell_price' => 1000000, 'avg_cost' => 500000, 'unit' => 'unit']);
        $receipt = StockReceipt::create(['number' => 'GR-1', 'warehouse_id' => $wh->id, 'received_on' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'qty' => 5, 'unit_cost' => 500000]);
        $receipt->post($keeper);

        $this->actingAs($sales)->get(route('admin.sales.sales-orders.index'))->assertInertia(fn (Assert $page) => $page->where('urls.create', route('admin.sales.sales-orders.create')));
        $this->get(route('admin.sales.sales-orders.create'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('admin/sales/sales-orders/form')->has('options.customers', 1));

        $this->post(route('admin.sales.sales-orders.store'), $this->orderPayload($customer, ['item_id' => $item->id, 'discount_pct' => 3]))->assertSessionHasNoErrors()->assertRedirect();
        $order = SalesOrder::firstOrFail();
        $this->assertSame([null, 'confirmed', $sales->id, 'PO-TLP-1', 'Jl. Merdeka 1'], [$order->quotation_id, $order->status, $order->owner_id, $order->customer_po_no, $order->delivery_address]);
        $this->assertSame(2153400.0, $order->total, '2 x 1 jt, diskon 3%, PPN 11%');

        $this->get(route('admin.sales.sales-orders.show', $order))->assertOk()->assertInertia(fn (Assert $page) => $page->where('order.quotation', null)->has('lines', 1));

        $this->actingAs($keeper);
        $this->post(route('admin.sales.delivery-orders.store'), [
            'sales_order_id' => $order->id, 'warehouse_id' => $wh->id, 'delivery_date' => today()->toDateString(),
            'lines' => [['sales_order_line_id' => $order->lines()->first()->id, 'qty' => 2, 'serials' => []]],
        ])->assertSessionHasNoErrors();
        $delivery = DeliveryOrder::firstOrFail();
        $this->post(route('admin.sales.delivery-orders.ship', $delivery))->assertSessionHas('success');
        foreach (['delivery', 'bast'] as $type) {
            $this->get(route('documents.pdf', ['type' => $type, 'id' => $delivery->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }

        $this->actingAs($finance)->post(route('admin.sales.delivery-orders.invoice', $delivery->fresh()))->assertRedirect();
        $this->assertSame($order->total, Invoice::firstOrFail()->total);
    }

    public function test_a_direct_order_is_validated_permissioned_and_keeps_the_discount_limits(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = $this->customer($sales);
        $other = $this->customer($this->user(Access::SALES), 'RS Lain');
        $item = Item::create(['sku' => 'PRB-1', 'name' => 'Probe', 'sell_price' => 1000000, 'avg_cost' => 900000, 'unit' => 'unit']);
        $store = route('admin.sales.sales-orders.store');

        $this->actingAs($sales);
        $this->post($store, [])->assertSessionHasErrors(['customer_id', 'order_date', 'lines']);
        $this->post($store, $this->orderPayload($other))->assertSessionHasErrors('customer_id');
        $this->post($store, $this->orderPayload($customer, ['qty' => 0]))->assertSessionHasErrors('lines.0.qty');
        $this->post($store, $this->orderPayload($customer, ['discount_pct' => 8]))->assertSessionHasErrors('lines', 'diskon manajer tidak lolos tanpa penawaran');
        $this->post($store, $this->orderPayload($customer, ['item_id' => $item->id, 'unit_price' => 800000]))->assertSessionHasErrors('lines', 'di bawah harga pokok');
        $this->assertSame(0, SalesOrder::count());

        $this->post($store, $this->orderPayload($customer, ['discount_pct' => 5]))->assertSessionHasNoErrors();
        $this->assertSame(1, SalesOrder::count());

        $director = $this->user(Access::DIREKTUR);
        $this->actingAs($director)->post($store, $this->orderPayload($this->customer($director, 'RS Direktur'), ['discount_pct' => 12]))->assertSessionHasNoErrors();
        $this->assertSame(2, SalesOrder::count());

        $keeper = $this->user(Access::GUDANG);
        $this->actingAs($keeper)->get(route('admin.sales.sales-orders.create'))->assertForbidden();
        $this->post($store, $this->orderPayload($customer))->assertForbidden();
        $this->get(route('admin.sales.sales-orders.index'))->assertInertia(fn (Assert $page) => $page->where('urls.create', null));
    }

    public function test_a_manager_creates_quotations_but_a_second_person_approves_their_discount(): void
    {
        $manager = $this->user(Access::MANAJER);
        $peer = $this->user(Access::MANAJER);
        $customer = $this->customer($manager);

        $this->actingAs($manager)->post(route('admin.sales.quotations.store'), [
            'customer_id' => $customer->id, 'quote_date' => today()->toDateString(), 'valid_until' => today()->addDays(30)->toDateString(),
            'lines' => [['description' => 'USG', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'discount_pct' => 8, 'tax_rate' => 0]],
        ])->assertSessionHasNoErrors();
        $quote = Quotation::firstOrFail();

        $this->post(route('admin.sales.quotations.submit', $quote));
        $this->assertSame('pending_approval', $quote->fresh()->status);
        $this->assertCount(1, $peer->notifications, 'manajer lain diberi tahu, pembuatnya tidak');
        $this->assertCount(0, $manager->notifications);

        $this->post(route('admin.sales.quotations.approve', $quote))->assertSessionHas('error', 'Penawaran buatan sendiri harus disetujui orang lain.');
        $this->assertSame('pending_approval', $quote->fresh()->status);

        $this->actingAs($peer);
        $this->post(route('admin.sales.quotations.approve', $quote))->assertSessionHas('success');
        $this->assertSame('approved', $quote->fresh()->status);
    }

    public function test_only_people_with_rights_over_the_quotation_can_print_or_open_it(): void
    {
        $sales = $this->user(Access::SALES);
        $other = $this->user(Access::SALES);
        $quote = Quotation::create(['customer_id' => $this->customer($sales)->id, 'owner_id' => $sales->id]);
        $quote->lines()->create(['description' => 'Alat', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);

        $this->actingAs($sales)->get(route('documents.pdf', ['type' => 'quotation', 'id' => $quote->id]))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($other)->get(route('documents.pdf', ['type' => 'quotation', 'id' => $quote->id]))->assertNotFound();
        $this->get(route('admin.sales.quotations.show', $quote))->assertNotFound();
        $this->actingAs($this->user(Access::TEKNISI))->get(route('documents.pdf', ['type' => 'quotation', 'id' => $quote->id]))->assertForbidden();
        $this->actingAs($sales)->get(route('documents.pdf', ['type' => 'rahasia', 'id' => 1]))->assertNotFound();
    }

    public function test_shipping_and_invoicing_through_the_screens(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $sales = $this->user(Access::SALES);
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $usg = Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'tracking' => 'serial', 'sell_price' => 1000000, 'warranty_months' => 12]);

        // Stok disiapkan lewat model (layar penerimaan barang milik domain Inventory).
        $receipt = StockReceipt::create(['number' => 'GR-1', 'warehouse_id' => $wh->id, 'received_on' => today()]);
        $receipt->lines()->create(['item_id' => $usg->id, 'qty' => 2, 'unit_cost' => 700000, 'serials' => ['SN-A', 'SN-B']]);
        $receipt->post($keeper);
        $this->assertSame(2.0, $usg->onHand());

        $quote = Quotation::create(['customer_id' => $this->customer($sales)->id, 'owner_id' => $sales->id, 'status' => 'accepted']);
        $quote->lines()->create(['item_id' => $usg->id, 'description' => 'USG 4D', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order = $quote->refresh()->toOrder($sales, 'PO-1');
        $orderLine = $order->lines()->first();

        $this->actingAs($keeper);
        $this->get(route('admin.sales.delivery-orders.create', ['order' => $order->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/delivery-orders/form')->where('defaults.sales_order_id', $order->id)->where("orderLines.{$order->id}.0.tracking", 'serial'));
        $payload = ['sales_order_id' => $order->id, 'warehouse_id' => $wh->id, 'delivery_date' => today()->toDateString(), 'lines' => [['sales_order_line_id' => $orderLine->id, 'qty' => 1, 'serials' => []]]];
        $this->post(route('admin.sales.delivery-orders.store'), $payload)->assertSessionHasErrors('lines.0.serials');

        $payload['lines'][0]['serials'] = ['SN-A'];
        $this->post(route('admin.sales.delivery-orders.store'), $payload)->assertSessionHasNoErrors();
        $delivery = DeliveryOrder::firstOrFail();
        $this->assertSame($usg->id, $delivery->lines()->first()->item_id, 'barang diambil dari baris pesanan');

        $this->post(route('admin.sales.delivery-orders.ship', $delivery))->assertSessionHas('success');
        $this->assertSame('shipped', $delivery->fresh()->status);
        $this->assertSame(1.0, $usg->onHand());
        $this->get(route('documents.pdf', ['type' => 'delivery', 'id' => $delivery->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->post(route('admin.sales.delivery-orders.invoice', $delivery))->assertForbidden();

        $this->actingAs($finance);
        $this->post(route('admin.sales.delivery-orders.invoice', $delivery->fresh()))->assertRedirect();
        $invoice = Invoice::firstOrFail();
        $this->assertSame(1110000.0, $invoice->total);
        $this->get(route('documents.pdf', ['type' => 'invoice', 'id' => $invoice->id]))->assertOk();
        $this->get(route('admin.sales.receivables-aging.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/sales/receivables-aging/index')->where('rows.0.name', 'RS Harapan')->where('grand', fn ($v) => (float) $v === 1110000.0));

        $this->post(route('admin.sales.invoices.payments.store', $invoice), ['amount' => 1110000, 'paid_on' => today()->toDateString(), 'method' => 'transfer'])->assertSessionHas('success');
        $this->assertSame('paid', $invoice->fresh()->paymentStatus());
    }

    public function test_the_pipeline_requires_a_reason_to_lose_and_winning_activates_the_customer(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = Customer::create(['name' => 'RS Baru', 'owner_id' => $sales->id, 'status' => 'prospect']);
        $this->actingAs($sales);

        $this->post(route('admin.sales.opportunities.store'), ['customer_id' => $customer->id, 'title' => 'Ventilator', 'stage' => 'lead', 'amount' => 50000000])->assertSessionHasNoErrors();
        $opportunity = Opportunity::firstOrFail();
        $this->assertSame($sales->id, $opportunity->owner_id);

        $this->post(route('admin.sales.opportunities.stage', $opportunity), ['stage' => 'lost', 'lost_reason' => ''])->assertSessionHasErrors('lost_reason');
        $this->post(route('admin.sales.opportunities.stage', $opportunity), ['stage' => 'won'])->assertSessionHasNoErrors();

        $this->assertSame('won', $opportunity->fresh()->stage);
        $this->assertSame('active', $customer->fresh()->status);
    }

    public function test_daily_reminders_expire_old_quotes_and_nudge_follow_ups_once(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = $this->customer($sales);
        $old = Quotation::create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'quote_date' => today()->subDays(40), 'valid_until' => today()->subDays(10), 'status' => 'sent']);
        $fresh = Quotation::create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'status' => 'sent']);
        CrmActivity::create(['customer_id' => $customer->id, 'user_id' => $sales->id, 'type' => 'call', 'summary' => 'Tanya anggaran', 'happened_at' => now()->subDays(3), 'next_follow_up' => today()]);

        $this->artisan('sales:remind')->assertSuccessful();
        $this->artisan('sales:remind')->assertSuccessful();

        $this->assertSame(['expired', 'sent'], [$old->fresh()->status, $fresh->fresh()->status]);
        $this->assertSame(['Tindak lanjut pelanggan'], $sales->fresh()->notifications->pluck('data.title')->all());
        $this->assertSame(route('admin.sales.crm-activities.index'), $sales->fresh()->notifications->first()->data['actions'][0]['url']);
    }

    public function test_each_role_reaches_only_its_own_sales_screens(): void
    {
        $screens = [
            'customers' => 'admin.sales.customers.index', 'quotations' => 'admin.sales.quotations.index', 'orders' => 'admin.sales.sales-orders.index',
            'deliveries' => 'admin.sales.delivery-orders.index', 'invoices' => 'admin.sales.invoices.index', 'settings' => 'admin.sales.settings.edit', 'aging' => 'admin.sales.receivables-aging.index',
        ];
        $expect = [
            Access::SALES => ['customers' => 200, 'quotations' => 200, 'orders' => 200, 'deliveries' => 200, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::GUDANG => ['customers' => 403, 'quotations' => 403, 'orders' => 200, 'deliveries' => 200, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::KEUANGAN => ['customers' => 200, 'quotations' => 200, 'orders' => 200, 'deliveries' => 200, 'invoices' => 200, 'settings' => 403, 'aging' => 200],
            Access::TEKNISI => ['customers' => 403, 'quotations' => 403, 'orders' => 403, 'deliveries' => 403, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::DIREKTUR => ['customers' => 200, 'quotations' => 200, 'orders' => 200, 'deliveries' => 200, 'invoices' => 200, 'settings' => 200, 'aging' => 200],
        ];

        foreach ($expect as $role => $statuses) {
            $this->actingAs($this->user($role));
            foreach ($screens as $key => $route) {
                $this->get(route($route))->assertStatus($statuses[$key], "$role -> $route");
            }
        }
    }

    public function test_the_sales_dashboard_cards_show_the_right_numbers(): void
    {
        $director = $this->user(Access::DIREKTUR);
        $customer = $this->customer($director);
        Opportunity::create(['customer_id' => $customer->id, 'title' => 'USG', 'amount' => 250000000, 'owner_id' => $director->id]);

        $this->actingAs($director)->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/dashboard')->where('sections', fn ($sections) => collect($sections)->contains(fn ($s) => $s['title'] === 'Penjualan'
                && collect($s['cards'])->contains(fn ($c) => $c['label'] === 'Pipeline berjalan' && $c['value'] === 'Rp 250.000.000'))));
        Carbon::setTestNow();
    }
}
