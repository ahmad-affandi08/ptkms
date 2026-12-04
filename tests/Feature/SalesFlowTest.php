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
use App\Domain\Site\Models\Inquiry;
use App\Filament\Resources\CustomerResource\Pages\CreateCustomer;
use App\Filament\Resources\CustomerResource\Pages\ListCustomers;
use App\Filament\Resources\DeliveryOrderResource\Pages\ListDeliveryOrders;
use App\Filament\Resources\InquiryResource\Pages\ManageInquiries;
use App\Filament\Resources\OpportunityResource\Pages\ManageOpportunities;
use App\Filament\Resources\QuotationResource\Pages\CreateQuotation;
use App\Filament\Resources\QuotationResource\Pages\ViewQuotation;
use App\Filament\Resources\StockReceiptResource\Pages\CreateStockReceipt;
use App\Filament\Resources\StockReceiptResource\Pages\ListStockReceipts;
use App\Models\User;
use App\Support\Access;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class SalesFlowTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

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
        $mine = $this->customer($andi, 'RS Harapan');
        $theirs = $this->customer($budi, 'Klinik Sehat');

        $this->actingAs($andi);
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$theirs]);
        Livewire::test(CreateCustomer::class)->fillForm(['name' => 'klinik  sehat', 'type' => 'clinic', 'status' => 'prospect', 'payment_terms_days' => 30])
            ->call('create')->assertHasFormErrors(['name']);
        $this->assertSame(2, Customer::count());

        $this->actingAs($admin);
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$mine, $theirs]);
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
        $this->get('/admin/opportunities')->assertOk();
        Livewire::test(ListCustomers::class)->assertCanSeeTableRecords([$team])->assertCanNotSeeTableRecords([$other]);
    }

    public function test_the_quotation_form_totals_and_the_approval_flow_end_to_end(): void
    {
        $sales = $this->user(Access::SALES);
        $manager = $this->user(Access::MANAJER);
        $customer = $this->customer($sales);
        $item = Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'sell_price' => 100000000, 'avg_cost' => 80000000, 'unit' => 'unit']);

        $this->actingAs($sales);
        Livewire::test(CreateQuotation::class)
            ->fillForm([
                'customer_id' => $customer->id, 'subject' => 'Pengadaan USG',
                'lines' => [['item_id' => $item->id, 'description' => 'USG 4D', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 100000000, 'discount_pct' => 8, 'tax_rate' => 11]],
            ])
            ->call('create')->assertHasNoFormErrors();

        $quote = Quotation::firstOrFail();
        $this->assertSame($sales->id, $quote->owner_id);
        $this->assertSame(184000000.0, $quote->total - $quote->tax_total, '2 x 100 jt dikurangi 8%');
        $this->assertSame(160000000.0, (float) $quote->lines()->first()->cost * 2, 'harga pokok diambil server dari barang');

        Livewire::test(ViewQuotation::class, ['record' => $quote->id])->callAction('submit')->assertHasNoActionErrors();
        $this->assertSame('pending_approval', $quote->fresh()->status);
        $this->assertCount(1, $manager->notifications, 'manajer diberi tahu');

        $this->actingAs($manager);
        $this->get('/admin/quotations')->assertOk()->assertSee($quote->number);
        Livewire::test(ViewQuotation::class, ['record' => $quote->id])->callAction('approve', ['note' => 'Silakan'])->assertHasNoActionErrors();
        $this->assertSame('approved', $quote->fresh()->status);

        $this->actingAs($sales);
        Livewire::test(ViewQuotation::class, ['record' => $quote->id])
            ->callAction('sent')
            ->callAction('accept', ['make_order' => true, 'po_no' => 'PO-77']);

        $order = SalesOrder::firstOrFail();
        $this->assertSame(['PO-77', 'accepted'], [$order->customer_po_no, $quote->fresh()->status]);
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
        $this->actingAs($this->user(Access::TEKNISI))->get(route('documents.pdf', ['type' => 'quotation', 'id' => $quote->id]))->assertForbidden();
        $this->actingAs($sales)->get(route('documents.pdf', ['type' => 'rahasia', 'id' => 1]))->assertNotFound();
    }

    public function test_receiving_goods_then_shipping_and_invoicing_through_the_screens(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $sales = $this->user(Access::SALES);
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $usg = Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'tracking' => 'serial', 'sell_price' => 1000000, 'warranty_months' => 12]);

        $this->actingAs($keeper);
        Livewire::test(CreateStockReceipt::class)
            ->fillForm(['warehouse_id' => $wh->id, 'received_on' => today()->toDateString(), 'lines' => [['item_id' => $usg->id, 'qty' => 2, 'unit_cost' => 700000, 'serials' => ['SN-A', 'SN-B']]]])
            ->call('create')->assertHasNoFormErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->assertStringContainsString('/GR/KMS/', $receipt->number);
        Livewire::test(ListStockReceipts::class)->callAction(TestAction::make('post')->table($receipt));
        $this->assertSame(2.0, $usg->onHand());

        $quote = Quotation::create(['customer_id' => $this->customer($sales)->id, 'owner_id' => $sales->id, 'status' => 'accepted']);
        $quote->lines()->create(['item_id' => $usg->id, 'description' => 'USG 4D', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order = $quote->refresh()->toOrder($sales, 'PO-1');

        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $wh->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $order->lines()->first()->id, 'qty' => 1, 'serials' => ['SN-A']]);
        $this->assertSame($usg->id, $delivery->lines()->first()->item_id, 'barang diambil dari baris pesanan');

        Livewire::test(ListDeliveryOrders::class)->callAction(TestAction::make('ship')->table($delivery))->assertHasNoActionErrors();
        $this->assertSame('shipped', $delivery->fresh()->status);
        $this->assertSame(1.0, $usg->onHand());

        $this->actingAs($keeper)->get(route('documents.pdf', ['type' => 'delivery', 'id' => $delivery->id]))->assertOk()->assertHeader('Content-Type', 'application/pdf');

        $this->actingAs($finance);
        Livewire::test(ListDeliveryOrders::class)->callAction(TestAction::make('invoice')->table($delivery->fresh()))->assertHasNoActionErrors();
        $invoice = Invoice::firstOrFail();
        $this->assertSame(1110000.0, $invoice->total);
        $this->get(route('documents.pdf', ['type' => 'invoice', 'id' => $invoice->id]))->assertOk();
        $this->get('/admin/receivables-aging')->assertOk()->assertSee('RS Harapan');
    }

    public function test_inquiries_become_prospects_without_duplicating_the_customer(): void
    {
        $sales = $this->user(Access::SALES);
        $inquiry = Inquiry::create(['name' => 'dr. Rina', 'institution' => 'RS Kasih', 'email' => 'rina@example.test', 'phone' => '0812', 'topic' => 'quotation', 'message' => 'Butuh 2 unit ventilator', 'status' => 'new']);

        $this->actingAs($sales);
        $this->actingAs($this->user(Access::DIREKTUR));
        Livewire::test(ManageInquiries::class)->callAction(TestAction::make('lead')->table($inquiry))->assertHasNoActionErrors();

        $opportunity = Opportunity::firstOrFail();
        $this->assertSame(['website', $inquiry->id, 'RS Kasih'], [$opportunity->source, $opportunity->inquiry_id, $opportunity->customer->name]);
        $this->assertSame('in_progress', $inquiry->fresh()->status);
        $this->assertSame('dr. Rina', $opportunity->customer->contacts()->first()->name);
        Livewire::test(ManageInquiries::class)->assertTableActionHidden('lead', $inquiry);
    }

    public function test_the_pipeline_requires_a_reason_to_lose_and_winning_activates_the_customer(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = Customer::create(['name' => 'RS Baru', 'owner_id' => $sales->id, 'status' => 'prospect']);
        $this->actingAs($sales);

        Livewire::test(ManageOpportunities::class)->callAction('create', ['customer_id' => $customer->id, 'title' => 'Ventilator', 'stage' => 'lead', 'amount' => 50000000])->assertHasNoActionErrors();
        $opportunity = Opportunity::firstOrFail();

        Livewire::test(ManageOpportunities::class)->callAction(TestAction::make('stage')->table($opportunity), ['stage' => 'lost', 'lost_reason' => ''])->assertHasActionErrors(['lost_reason']);
        Livewire::test(ManageOpportunities::class)->callAction(TestAction::make('stage')->table($opportunity), ['stage' => 'won'])->assertHasNoActionErrors();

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
    }

    public function test_each_role_reaches_only_its_own_sales_and_stock_screens(): void
    {
        $screens = ['customers' => '/admin/customers', 'quotations' => '/admin/quotations', 'items' => '/admin/items', 'receipts' => '/admin/stock-receipts', 'invoices' => '/admin/invoices', 'settings' => '/admin/sales-settings-page', 'aging' => '/admin/receivables-aging'];
        $expect = [
            Access::SALES => ['customers' => 200, 'quotations' => 200, 'items' => 200, 'receipts' => 403, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::GUDANG => ['customers' => 403, 'quotations' => 403, 'items' => 200, 'receipts' => 200, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::KEUANGAN => ['customers' => 200, 'quotations' => 200, 'items' => 403, 'receipts' => 403, 'invoices' => 200, 'settings' => 403, 'aging' => 200],
            Access::TEKNISI => ['customers' => 403, 'quotations' => 403, 'items' => 403, 'receipts' => 403, 'invoices' => 403, 'settings' => 403, 'aging' => 403],
            Access::DIREKTUR => ['customers' => 200, 'quotations' => 200, 'items' => 200, 'receipts' => 200, 'invoices' => 200, 'settings' => 200, 'aging' => 200],
        ];

        foreach ($expect as $role => $statuses) {
            $this->actingAs($this->user($role));
            foreach ($screens as $key => $url) {
                $this->get($url)->assertStatus($statuses[$key], "$role -> $url");
            }
            $role === Access::TEKNISI ? $this->get('/admin')->assertRedirect() : $this->get('/admin')->assertOk();
        }
    }

    public function test_the_sales_and_stock_widgets_show_the_right_numbers(): void
    {
        $director = $this->user(Access::DIREKTUR);
        $customer = $this->customer($director);
        Opportunity::create(['customer_id' => $customer->id, 'title' => 'USG', 'amount' => 250000000, 'owner_id' => $director->id]);
        Item::create(['sku' => 'LOW', 'name' => 'Gel USG', 'min_stock' => 5, 'sell_price' => 1000]);
        Item::create(['sku' => 'LIC', 'name' => 'Ventilator', 'registration_expires' => today()->addDays(30), 'sell_price' => 1000]);

        $this->actingAs($director)->get('/admin')->assertOk()->assertSee('Pipeline berjalan')->assertSee('Rp 250.000.000')
            ->assertSee('Stok di bawah minimum')->assertSee('Gel USG')->assertSee('Ventilator');
        Carbon::setTestNow();
    }
}
