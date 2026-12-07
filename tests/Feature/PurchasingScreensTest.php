<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar domain Pembelian dan Utang Usaha: pemasok, pesanan, tagihan, pembayaran, umur utang, dan aturan pembelian. */
class PurchasingScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru
        $this->app->register(PurchasingServiceProvider::class);
        $this->app->register(InventoryServiceProvider::class); // "Terima barang" bermuara di layar penerimaan
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function as(string $role, string ...$permissions): User
    {
        $user = $this->user($role, ...$permissions);
        $this->actingAs($user);

        return $user;
    }

    private function supplier(string $name = 'PT Medika Prima'): Supplier
    {
        return Supplier::create(['name' => $name, 'payment_terms_days' => 30]);
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::first() ?? Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
    }

    private function item(): Item
    {
        return Item::first() ?? Item::create(['sku' => 'TIP-1', 'name' => 'Tip USG', 'sell_price' => 1500000, 'unit' => 'unit']);
    }

    private function orderPayload(Supplier $supplier, float $qty = 2, float $price = 500000, array $extra = []): array
    {
        return $extra + [
            'supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse()->id, 'order_date' => today()->toDateString(),
            'lines' => [['item_id' => $this->item()->id, 'description' => 'Tip USG', 'qty' => $qty, 'unit' => 'unit', 'unit_price' => $price, 'discount_pct' => 0, 'tax_rate' => 11]],
        ];
    }

    /** Pesanan 10 unit @ Rp 1.000.000 + PPN 11%, sudah disetujui. */
    private function approvedOrder(?Supplier $supplier = null, float $qty = 10): PurchaseOrder
    {
        $order = PurchaseOrder::create(['supplier_id' => ($supplier ?? $this->supplier())->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $this->user(Access::GUDANG)->id]);
        $order->lines()->create(['item_id' => $this->item()->id, 'description' => 'Tip USG', 'qty' => $qty, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);

        return $order->refresh();
    }

    private function receive(PurchaseOrder $order, float $qty): void
    {
        $receipt = $order->receive();
        $receipt->lines()->update(['qty' => $qty]);
        $receipt->post($this->user(Access::GUDANG));
        $order->refresh(); // receive() menyimpan baris pesanan di memori; muat ulang supaya jumlah diterima terbaru
    }

    private function openBill(Supplier $supplier, float $amount, string $no): SupplierBill
    {
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => $no]);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => $amount, 'tax_rate' => 0]);
        $bill->refresh()->post($this->user(Access::KEUANGAN));

        return $bill->refresh();
    }

    public function test_each_role_reaches_only_its_purchasing_screens(): void
    {
        $screens = ['suppliers.index', 'purchase-orders.index', 'supplier-bills.index', 'supplier-payments.index', 'payables-aging', 'settings'];
        $expect = [
            Access::GUDANG => [200, 200, 200, 200, 200, 403],
            Access::KEUANGAN => [200, 200, 200, 200, 200, 403],
            Access::MANAJER => [200, 200, 200, 200, 200, 403],
            Access::SALES => [403, 403, 403, 403, 403, 403],
            Access::TEKNISI => [403, 403, 403, 403, 403, 403],
            Access::DIREKTUR => [200, 200, 200, 200, 200, 200],
        ];

        foreach ($expect as $role => $statuses) {
            $this->as($role);
            foreach ($screens as $i => $name) {
                $this->get(route("admin.purchasing.$name"))->assertStatus($statuses[$i], "$role -> $name");
            }
        }

        auth()->logout();
        $this->get(route('admin.purchasing.purchase-orders.index'))->assertRedirect(route('admin.login'));
    }

    public function test_the_navigation_lists_purchasing_entries_by_permission(): void
    {
        $nav = fn (User $u) => collect(Registry::nav($u, Request::create('/admin')))->mapWithKeys(fn ($g) => [$g['group'] => collect($g['items'])->pluck('label')->all()])->all();

        $this->assertSame(['Pembelian' => ['Pemasok', 'Pesanan Pembelian', 'Tagihan Pemasok', 'Pembayaran Pemasok', 'Retur Pembelian', 'Umur Utang']], collect($nav($this->user(Access::GUDANG)))->only(['Pembelian', 'Utang Usaha'])->all());
        $this->assertSame(['Pemasok', 'Pesanan Pembelian', 'Tagihan Pemasok', 'Pembayaran Pemasok', 'Retur Pembelian', 'Umur Utang', 'Aturan Pembelian'], $nav($this->user(Access::DIREKTUR))['Pembelian']);
        $this->assertArrayNotHasKey('Pembelian', $nav($this->user(Access::SALES)));
    }

    public function test_suppliers_are_managed_by_the_right_role_and_the_bank_account_is_stored_encrypted(): void
    {
        $this->as(Access::GUDANG);
        $store = route('admin.purchasing.suppliers.store');

        $this->post($store, ['name' => 'PT Medika Prima', 'payment_terms_days' => 14, 'bank_name' => 'BCA', 'bank_account' => '123-456', 'is_active' => true])->assertRedirect(route('admin.purchasing.suppliers.index'));
        $this->post($store, ['name' => 'pt medika  prima', 'payment_terms_days' => 14])->assertSessionHasErrors('name');
        $this->post($store, ['name' => 'PT Lain', 'payment_terms_days' => 999, 'email' => 'bukan-email'])->assertSessionHasErrors(['payment_terms_days', 'email']);

        $supplier = Supplier::firstOrFail();
        $this->assertSame('123-456', $supplier->bank_account);
        $this->assertNotSame('123-456', $supplier->getRawOriginal('bank_account'), 'rekening tersimpan terenkripsi');
        $this->get(route('admin.purchasing.suppliers.edit', $supplier))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/suppliers/form')->where('supplier.bank_account', '123-456'));

        $this->put(route('admin.purchasing.suppliers.update', $supplier), ['name' => 'PT Medika Prima', 'payment_terms_days' => 45, 'bank_account' => '', 'is_active' => false])->assertSessionHasNoErrors();
        $this->assertSame(45, $supplier->fresh()->payment_terms_days);
        $this->assertNull($supplier->fresh()->bank_account, 'kolom yang dikosongkan ikut terhapus');

        // Daftar awalnya hanya pemasok aktif; rekening tidak ikut dikirim ke daftar.
        $this->get(route('admin.purchasing.suppliers.index'))->assertInertia(fn (Assert $p) => $p->has('table.data', 0));
        $this->get(route('admin.purchasing.suppliers.index', ['filters' => ['active' => 'all']]))->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->missing('table.data.0.bank_account'));
    }

    public function test_only_supplier_managers_edit_suppliers_and_only_debt_roles_see_what_is_owed(): void
    {
        $supplier = $this->supplier();
        $this->openBill($supplier, 500000, 'S-1');

        $this->as(Access::KEUANGAN);
        $this->get(route('admin.purchasing.suppliers.index'))->assertInertia(fn (Assert $p) => $p->where('show_debt', true)->where('table.data.0.outstanding', 500000)->where('table.data.0.url', null));
        $this->get(route('admin.purchasing.suppliers.create'))->assertForbidden();
        $this->get(route('admin.purchasing.suppliers.edit', $supplier))->assertForbidden();
        $this->put(route('admin.purchasing.suppliers.update', $supplier), ['name' => 'X', 'payment_terms_days' => 1])->assertForbidden();

        $this->as(Access::GUDANG);
        $this->get(route('admin.purchasing.suppliers.index'))->assertInertia(fn (Assert $p) => $p->where('show_debt', false)->where('table.data.0.outstanding', null)->where('table.data.0.url', route('admin.purchasing.suppliers.edit', $supplier)));
    }

    public function test_the_whole_purchase_to_payment_flow_works_through_the_screens(): void
    {
        $buyer = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $supplier = $this->supplier();

        $this->actingAs($buyer);
        $this->item();
        $this->get(route('admin.purchasing.purchase-orders.create'))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/purchase-orders/form')->has('items', 1)->where('order.lines.0.qty', 1));
        $this->post(route('admin.purchasing.purchase-orders.store'), $this->orderPayload($supplier))->assertSessionHasNoErrors();
        $order = PurchaseOrder::firstOrFail();
        $this->assertSame(1110000.0, $order->total);
        $this->assertSame($buyer->id, $order->created_by);
        $this->assertSame('draft', $order->status);
        $this->get(route('admin.purchasing.purchase-orders.index'))->assertInertia(fn (Assert $p) => $p->where('table.data.0.number', $order->number));

        $this->post(route('admin.purchasing.purchase-orders.submit', $order))->assertSessionHas('success');
        $this->assertSame('approved', $order->fresh()->status, 'di bawah batas persetujuan');
        $this->get(route('admin.purchasing.purchase-orders.show', $order))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/purchase-orders/show')
            ->where('abilities.receive', true)->where('abilities.bill', false)->where('abilities.edit', false)->where('urls.pdf', route('documents.pdf', ['type' => 'purchase', 'id' => $order->id])));

        $this->post(route('admin.purchasing.purchase-orders.receive', $order))->assertRedirect(route('admin.inventory.stock-receipts.edit', StockReceipt::firstOrFail()));
        $receipt = StockReceipt::firstOrFail();
        $this->assertSame($order->id, $receipt->purchase_order_id);
        $this->post(route('admin.purchasing.purchase-orders.receive', $order))->assertSessionHas('error'); // masih ada draf
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertSessionHas('success');
        $this->assertSame('received', $order->fresh()->status);

        $this->actingAs($finance);
        $this->post(route('admin.purchasing.purchase-orders.bill', $order), ['supplier_invoice_no' => 'INV-77'])->assertRedirect(route('admin.purchasing.supplier-bills.edit', SupplierBill::firstOrFail()));
        $bill = SupplierBill::firstOrFail();
        $this->post(route('admin.purchasing.purchase-orders.bill', $order), ['supplier_invoice_no' => 'INV-77'])->assertSessionHas('error'); // nomor faktur ganda
        $this->post(route('admin.purchasing.supplier-bills.post', $bill))->assertRedirect(route('admin.purchasing.supplier-bills.show', $bill));
        $this->assertSame('open', $bill->fresh()->status);

        $payment = fn (float $amount) => ['supplier_id' => $supplier->id, 'paid_on' => today()->toDateString(), 'method' => 'transfer', 'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => $amount]]];
        $this->post(route('admin.purchasing.supplier-payments.store'), $payment(99999999))->assertSessionHasErrors('allocations.0.amount');
        $this->post(route('admin.purchasing.supplier-payments.store'), $payment($bill->total))->assertSessionHasNoErrors();
        $paid = SupplierPayment::firstOrFail();
        $this->assertSame($bill->total, $paid->amount);
        $this->assertSame($finance->id, $paid->created_by);
        $this->assertCount(1, $manager->notifications);

        $this->post(route('admin.purchasing.supplier-payments.approve', $paid))->assertForbidden(); // keuangan tidak punya izin menyetujui
        $this->actingAs($manager);
        $this->post(route('admin.purchasing.supplier-payments.approve', $paid))->assertSessionHas('success');
        $this->assertSame('paid', $paid->fresh()->status);
        $this->assertSame('paid', $bill->fresh()->paymentStatus());
    }

    public function test_a_large_order_waits_for_someone_else_and_can_be_sent_back(): void
    {
        Setting::put(['po_approval_threshold' => 1000000], 'purchasing');
        $buyer = $this->user(Access::GUDANG);
        $manager = $this->user(Access::MANAJER);
        $order = $this->approvedOrder();
        $order->update(['status' => 'draft', 'created_by' => $buyer->id]);

        $this->actingAs($buyer)->post(route('admin.purchasing.purchase-orders.submit', $order))->assertSessionHas('success');
        $this->assertSame('pending_approval', $order->fresh()->status);
        $this->assertCount(1, $manager->notifications);
        $this->post(route('admin.purchasing.purchase-orders.approve', $order))->assertForbidden();
        $this->get(route('admin.purchasing.purchase-orders.show', $order))->assertInertia(fn (Assert $p) => $p->where('abilities.decide', false));

        $this->actingAs($manager);
        $this->get(route('admin.purchasing.purchase-orders.show', $order))->assertInertia(fn (Assert $p) => $p->where('abilities.decide', true));
        $this->post(route('admin.purchasing.purchase-orders.send-back', $order), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.purchasing.purchase-orders.send-back', $order), ['note' => 'Harga terlalu tinggi'])->assertSessionHas('success');
        $this->assertSame('draft', $order->fresh()->status);
        $this->assertSame('Harga terlalu tinggi', $order->fresh()->approval_note);

        $this->actingAs($buyer)->post(route('admin.purchasing.purchase-orders.submit', $order));
        $this->actingAs($manager)->post(route('admin.purchasing.purchase-orders.approve', $order), ['note' => 'Silakan'])->assertSessionHas('success');
        $this->assertSame('approved', $order->fresh()->status);
        $this->assertSame($manager->id, $order->fresh()->approved_by);
    }

    public function test_a_director_who_raised_the_order_cannot_approve_it_through_the_screen(): void
    {
        Setting::put(['po_approval_threshold' => 1000], 'purchasing');
        $director = $this->as(Access::DIREKTUR);
        $order = $this->approvedOrder();
        $order->update(['status' => 'pending_approval', 'created_by' => $director->id]);

        $this->post(route('admin.purchasing.purchase-orders.approve', $order))->assertSessionHas('error');
        $this->assertSame('pending_approval', $order->fresh()->status);
    }

    public function test_a_draft_order_can_be_edited_but_a_submitted_one_is_locked_and_the_action_rules_hold(): void
    {
        $buyer = $this->as(Access::GUDANG);
        $supplier = $this->supplier();
        $this->post(route('admin.purchasing.purchase-orders.store'), $this->orderPayload($supplier));
        $order = PurchaseOrder::firstOrFail();

        $this->get(route('admin.purchasing.purchase-orders.edit', $order))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/purchase-orders/form')->where('order.lines.0.qty', 2));
        $this->put(route('admin.purchasing.purchase-orders.update', $order), $this->orderPayload($supplier, 3, 100000, ['subject' => 'Tip pengganti']))->assertRedirect(route('admin.purchasing.purchase-orders.show', $order));
        $this->assertSame(333000.0, $order->fresh()->total);
        $this->assertSame(1, $order->lines()->count());
        $this->put(route('admin.purchasing.purchase-orders.update', $order), $this->orderPayload($supplier, 0))->assertSessionHasErrors('lines.0.qty');
        $this->put(route('admin.purchasing.purchase-orders.update', $order), $this->orderPayload($supplier, 1, 1, ['expected_date' => today()->subDay()->toDateString()]))->assertSessionHasErrors('expected_date');
        $inactive = $this->supplier('PT Mati');
        $inactive->update(['is_active' => false]);
        $this->put(route('admin.purchasing.purchase-orders.update', $order), $this->orderPayload($inactive))->assertSessionHasErrors('supplier_id');

        $this->post(route('admin.purchasing.purchase-orders.close', $order))->assertSessionHas('error'); // hanya yang diterima sebagian
        $this->post(route('admin.purchasing.purchase-orders.submit', $order));
        $this->put(route('admin.purchasing.purchase-orders.update', $order), $this->orderPayload($supplier))->assertSessionHas('error');
        $this->get(route('admin.purchasing.purchase-orders.edit', $order))->assertRedirect(route('admin.purchasing.purchase-orders.show', $order));

        $this->post(route('admin.purchasing.purchase-orders.cancel', $order))->assertSessionHas('success');
        $this->assertSame('cancelled', $order->fresh()->status);

        $part = $this->approvedOrder();
        $this->receive($part, 4);
        $this->post(route('admin.purchasing.purchase-orders.cancel', $part))->assertSessionHas('error'); // sudah ada barang diterima
        $this->post(route('admin.purchasing.purchase-orders.close', $part))->assertSessionHas('success');
        $this->assertSame('closed', $part->fresh()->status);
        $this->assertNotNull($buyer);
    }

    public function test_purchase_order_actions_are_closed_to_roles_without_the_right(): void
    {
        $order = $this->approvedOrder();
        $actions = ['submit', 'approve', 'send-back', 'receive', 'bill', 'close', 'cancel'];

        foreach ([Access::SALES, Access::TEKNISI] as $role) {
            $this->as($role);
            $this->get(route('admin.purchasing.purchase-orders.show', $order))->assertForbidden();
            foreach ($actions as $action) {
                $this->post(route("admin.purchasing.purchase-orders.$action", $order))->assertForbidden();
            }
        }

        // Keuangan hanya mencatat tagihan; manajer hanya memutuskan; keduanya tidak membuat atau menerima pesanan.
        $this->as(Access::KEUANGAN);
        foreach (['submit', 'approve', 'receive', 'close', 'cancel'] as $action) {
            $this->post(route("admin.purchasing.purchase-orders.$action", $order))->assertForbidden();
        }
        $this->get(route('admin.purchasing.purchase-orders.create'))->assertForbidden();
        $this->as(Access::MANAJER);
        foreach (['submit', 'receive', 'bill', 'close', 'cancel'] as $action) {
            $this->post(route("admin.purchasing.purchase-orders.$action", $order))->assertForbidden();
        }
        $this->post(route('admin.purchasing.purchase-orders.store'), $this->orderPayload($order->supplier))->assertForbidden();
        $this->as(Access::GUDANG);
        $this->post(route('admin.purchasing.purchase-orders.bill', $order), ['supplier_invoice_no' => 'X'])->assertForbidden();
        $this->assertSame('approved', $order->fresh()->status);
    }

    public function test_a_direct_bill_takes_an_expense_account_and_follows_the_supplier_terms(): void
    {
        Chart::ensure();
        $this->as(Access::KEUANGAN);
        $supplier = $this->supplier();
        $supplier->update(['payment_terms_days' => 14]);
        $expense = Account::usable()->where('type', 'expense')->firstOrFail();
        $store = route('admin.purchasing.supplier-bills.store');
        $payload = fn (array $extra = []) => $extra + [
            'supplier_id' => $supplier->id, 'supplier_invoice_no' => 'ONG-1', 'bill_date' => '2026-12-01',
            'lines' => [['account_id' => $expense->id, 'description' => 'Ongkir', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 10000, 'discount_pct' => 0, 'tax_rate' => 0]],
        ];

        $this->post($store, $payload())->assertSessionHasNoErrors();
        $bill = SupplierBill::firstOrFail();
        $this->assertSame('2026-12-15', $bill->due_date->toDateString(), 'jatuh tempo kosong mengikuti termin');
        $this->assertSame($expense->id, $bill->lines()->first()->account_id);
        $this->assertSame(10000.0, $bill->total);

        $this->post($store, $payload())->assertSessionHasErrors('supplier_invoice_no');
        $this->post($store, $payload(['supplier_id' => $this->supplier('PT Lain')->id]))->assertSessionHasNoErrors(); // nomor yang sama boleh untuk pemasok lain
        $this->post($store, $payload(['supplier_invoice_no' => 'ONG-2', 'lines' => [['account_id' => Account::where('type', 'revenue')->value('id'), 'description' => 'x', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1]]]))->assertSessionHasErrors('lines.0.account_id');
        $this->post($store, $payload(['supplier_invoice_no' => 'ONG-3', 'lines' => [['purchase_order_line_id' => 1, 'description' => 'x', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1]]]))->assertSessionHasErrors('lines.0.purchase_order_line_id');

        $this->put(route('admin.purchasing.supplier-bills.update', $bill), $payload(['due_date' => '2026-12-31', 'notes' => 'Revisi']))->assertRedirect(route('admin.purchasing.supplier-bills.show', $bill));
        $this->assertSame('2026-12-31', $bill->fresh()->due_date->toDateString());

        $this->post(route('admin.purchasing.supplier-bills.post', $bill));
        $this->assertSame('open', $bill->fresh()->status);
        $this->put(route('admin.purchasing.supplier-bills.update', $bill), $payload())->assertSessionHas('error');
        $this->delete(route('admin.purchasing.supplier-bills.destroy', $bill))->assertSessionHas('error');
        $this->get(route('admin.purchasing.supplier-bills.edit', $bill))->assertRedirect(route('admin.purchasing.supplier-bills.show', $bill));

        $draft = SupplierBill::where('status', 'draft')->firstOrFail();
        $this->delete(route('admin.purchasing.supplier-bills.destroy', $draft))->assertRedirect(route('admin.purchasing.supplier-bills.index'));
        $this->assertNull(SupplierBill::find($draft->id));
    }

    public function test_a_bill_from_an_order_keeps_its_supplier_and_order_lines_and_a_price_difference_holds_it(): void
    {
        $order = $this->approvedOrder();
        $this->receive($order, 10);
        $finance = $this->as(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $bill = SupplierBill::fromOrder($order, 'INV-HI', $finance);
        $orderLine = $order->lines()->first();
        $other = $this->supplier('PT Lain');
        $payload = fn (array $line, array $extra = []) => $extra + ['supplier_id' => $other->id, 'supplier_invoice_no' => 'INV-HI', 'bill_date' => today()->toDateString(), 'lines' => [$line]];

        $update = route('admin.purchasing.supplier-bills.update', $bill);
        $this->put($update, $payload(['purchase_order_line_id' => $orderLine->id, 'description' => 'Tip USG', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1100000, 'discount_pct' => 0, 'tax_rate' => 11]))->assertSessionHasNoErrors();
        $this->assertSame($order->supplier_id, $bill->fresh()->supplier_id, 'pemasok tagihan dari pesanan terkunci');
        $this->assertSame($orderLine->id, $bill->lines()->first()->purchase_order_line_id);
        $this->put($update, $payload(['purchase_order_line_id' => 999999, 'description' => 'Curang', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1]))->assertSessionHasErrors('lines.0.purchase_order_line_id');
        $this->get(route('admin.purchasing.supplier-bills.edit', $bill))->assertInertia(fn (Assert $p) => $p->where('bill.purchase_order.number', $order->number)->where('bill.lines.0.purchase_order_line_id', $orderLine->id));

        $this->post(route('admin.purchasing.supplier-bills.post', $bill))->assertSessionHas('success');
        $this->assertSame('hold', $bill->fresh()->status);
        $this->assertCount(1, $manager->notifications);
        $this->get(route('admin.purchasing.supplier-bills.index', ['filters' => ['scope' => 'hold']]))->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.status', 'hold'));

        $this->post(route('admin.purchasing.supplier-bills.release', $bill), ['note' => 'ok'])->assertForbidden(); // keuangan tidak berwenang melepas
        $this->actingAs($manager);
        $this->post(route('admin.purchasing.supplier-bills.release', $bill), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.purchasing.supplier-bills.release', $bill), ['note' => 'Harga naik disetujui pemasok'])->assertSessionHas('success');
        $this->assertSame('open', $bill->fresh()->status);

        $this->actingAs($finance);
        $this->put(route('admin.purchasing.supplier-bills.tax-number', $bill), ['tax_invoice_no' => '010.000-26.00000001'])->assertSessionHas('success');
        $this->assertSame('010.000-26.00000001', $bill->fresh()->tax_invoice_no);
        $this->post(route('admin.purchasing.supplier-bills.void', $bill), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.purchasing.supplier-bills.void', $bill), ['reason' => 'Salah catat'])->assertSessionHas('success');
        $this->assertSame('void', $bill->fresh()->status);
        $this->assertSame(0.0, (float) $orderLine->fresh()->qty_billed);
        $this->get(route('admin.purchasing.supplier-bills.show', $bill))->assertInertia(fn (Assert $p) => $p->where('bill.status', 'void')->where('abilities.void', false));
    }

    public function test_the_user_who_posted_a_held_bill_cannot_release_it_themselves(): void
    {
        $order = $this->approvedOrder();
        $this->receive($order, 10);
        $director = $this->as(Access::DIREKTUR);
        $bill = SupplierBill::fromOrder($order, 'INV-X', $director);
        $bill->lines()->update(['unit_price' => 1200000]);
        $this->post(route('admin.purchasing.supplier-bills.post', $bill->refresh()))->assertSessionMissing('error');
        $this->assertSame('hold', $bill->fresh()->status);

        $this->get(route('admin.purchasing.supplier-bills.show', $bill))->assertInertia(fn (Assert $p) => $p->where('abilities.release', false));
        $this->post(route('admin.purchasing.supplier-bills.release', $bill), ['note' => 'sendiri'])->assertSessionHas('error');
        $this->assertSame('hold', $bill->fresh()->status);
    }

    public function test_the_bill_list_defaults_to_unpaid_and_filters_overdue(): void
    {
        $supplier = $this->supplier();
        $fresh = $this->openBill($supplier, 100, 'N-1');
        $late = $this->openBill($supplier, 200, 'N-2');
        $late->update(['due_date' => today()->subDays(10)]);
        $paid = $this->openBill($supplier, 300, 'N-3');
        $paid->update(['paid_total' => 300]);
        $this->as(Access::KEUANGAN);

        $numbers = fn (array $query = []) => collect($this->get(route('admin.purchasing.supplier-bills.index', $query))->viewData('page')['props']['table']['data'])->pluck('number')->all();
        $this->assertEqualsCanonicalizing([$fresh->number, $late->number], $numbers());
        $this->assertSame([$late->number], $numbers(['filters' => ['scope' => 'overdue']]));
        $this->assertCount(3, $numbers(['filters' => ['scope' => 'all']]));
        $this->assertSame([$paid->number], $numbers(['filters' => ['scope' => 'all'], 'search' => 'N-3']));
    }

    public function test_supplier_payments_need_valid_open_bills_and_a_second_person_to_approve(): void
    {
        $supplier = $this->supplier();
        $other = $this->supplier('PT Lain');
        $good = $this->openBill($supplier, 1000000, 'G-1');
        $foreign = $this->openBill($other, 1000000, 'F-1');
        $finance = $this->as(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $store = route('admin.purchasing.supplier-payments.store');
        $base = ['supplier_id' => $supplier->id, 'paid_on' => today()->toDateString(), 'method' => 'transfer'];

        $this->get(route('admin.purchasing.supplier-payments.create'))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/supplier-payments/form')->has("bills.{$supplier->id}", 1)->has('accounts'));
        $this->post($store, $base + ['allocations' => [['supplier_bill_id' => $foreign->id, 'amount' => 1000]]])->assertSessionHasErrors('allocations.0.supplier_bill_id');
        $this->post($store, $base + ['allocations' => [['supplier_bill_id' => $good->id, 'amount' => 2000000]]])->assertSessionHasErrors('allocations.0.amount');
        $this->post($store, $base + ['allocations' => [['supplier_bill_id' => $good->id, 'amount' => 0]]])->assertSessionHasErrors('allocations.0.amount');
        $this->post($store, $base + ['allocations' => []])->assertSessionHasErrors('allocations');
        $this->post($store, $base + ['allocations' => [['supplier_bill_id' => $good->id, 'amount' => 500000], ['supplier_bill_id' => $good->id, 'amount' => 100]]])->assertSessionHasErrors('allocations.0.supplier_bill_id');
        $this->assertSame(0, SupplierPayment::count());

        Chart::ensure();
        $bank = Account::usable()->where('is_bank', true)->firstOrFail();
        $this->post($store, $base + ['account_id' => $bank->id, 'reference' => 'TRF-1', 'allocations' => [['supplier_bill_id' => $good->id, 'amount' => 600000]]])->assertSessionHasNoErrors();
        $payment = SupplierPayment::firstOrFail();
        $this->assertSame(600000.0, $payment->amount);
        $this->assertSame($bank->id, $payment->account_id);
        $this->assertCount(1, $manager->notifications);
        $this->get(route('admin.purchasing.supplier-payments.show', $payment))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/supplier-payments/show')->where('abilities.approve', false)->where('abilities.cancel', true)->where('payment.account', $bank->label()));

        // Pembuat tidak bisa membatalkan atas nama orang lain tanpa wewenang, tetapi bisa membatalkan pengajuannya sendiri.
        $this->post(route('admin.purchasing.supplier-payments.cancel', $payment), ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post(route('admin.purchasing.supplier-payments.cancel', $payment), ['reason' => 'Ganti rencana'])->assertSessionHas('success');
        $this->assertSame('cancelled', $payment->fresh()->status);
        $this->post(route('admin.purchasing.supplier-payments.cancel', $payment), ['reason' => 'lagi'])->assertSessionHas('error');

        $this->post($store, $base + ['allocations' => [['supplier_bill_id' => $good->id, 'amount' => 1000000]]]);
        $second = SupplierPayment::where('status', 'pending')->firstOrFail();
        $this->actingAs($manager);
        $this->get(route('admin.purchasing.supplier-payments.show', $second))->assertInertia(fn (Assert $p) => $p->where('abilities.approve', true));
        $this->post(route('admin.purchasing.supplier-payments.approve', $second))->assertSessionHas('success');
        $this->assertSame('paid', $good->fresh()->paymentStatus());
        $this->post(route('admin.purchasing.supplier-payments.approve', $second))->assertSessionHas('error');
        $this->assertSame(1000000.0, $good->fresh()->paid_total);
        $this->assertNotNull($finance);
    }

    public function test_the_creator_cannot_approve_their_own_payment_even_with_the_approval_right(): void
    {
        $supplier = $this->supplier();
        $bill = $this->openBill($supplier, 1000000, 'D-1');
        $director = $this->as(Access::DIREKTUR);

        $this->post(route('admin.purchasing.supplier-payments.store'), ['supplier_id' => $supplier->id, 'paid_on' => today()->toDateString(), 'method' => 'transfer', 'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => 1000000]]]);
        $payment = SupplierPayment::firstOrFail();
        $this->assertSame($director->id, $payment->created_by);
        $this->post(route('admin.purchasing.supplier-payments.approve', $payment))->assertSessionHas('error');
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame(0.0, $bill->fresh()->paid_total);
    }

    public function test_payments_and_bills_are_closed_to_roles_without_payables_rights(): void
    {
        $supplier = $this->supplier();
        $bill = $this->openBill($supplier, 100000, 'Z-1');
        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $this->user(Access::KEUANGAN)->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 1000]);

        $this->as(Access::GUDANG); // pembelian.lihat: boleh melihat, tidak boleh mengubah utang
        $this->get(route('admin.purchasing.supplier-bills.show', $bill))->assertOk();
        $this->get(route('admin.purchasing.supplier-payments.show', $payment))->assertOk();
        $this->get(route('admin.purchasing.supplier-bills.create'))->assertForbidden();
        $this->get(route('admin.purchasing.supplier-payments.create'))->assertForbidden();
        $this->post(route('admin.purchasing.supplier-bills.post', $bill))->assertForbidden();
        $this->post(route('admin.purchasing.supplier-bills.void', $bill), ['reason' => 'x'])->assertForbidden();
        $this->post(route('admin.purchasing.supplier-bills.release', $bill), ['note' => 'x'])->assertForbidden();
        $this->post(route('admin.purchasing.supplier-payments.approve', $payment))->assertForbidden();
        $this->post(route('admin.purchasing.supplier-payments.cancel', $payment), ['reason' => 'x'])->assertForbidden();
        $this->assertSame('pending', $payment->fresh()->status);
        $this->assertSame('open', $bill->fresh()->status);
    }

    public function test_payables_aging_lists_each_supplier_by_overdue_bucket(): void
    {
        $a = $this->supplier('PT A');
        $b = $this->supplier('PT B');
        $this->openBill($a, 100, 'C-1');
        $this->openBill($b, 400, 'E-1')->update(['due_date' => today()->subDays(100)]);
        $this->as(Access::KEUANGAN);

        $this->get(route('admin.purchasing.payables-aging'))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/payables-aging')
            ->has('rows', 2)->where('rows.0.name', 'PT B')->where('rows.0.over', 400)->where('rows.1.current', 100)->where('grand', 500)->where('totals.over', 400)->has('buckets'));
    }

    public function test_purchasing_rules_can_be_changed_only_by_those_who_may_and_are_validated(): void
    {
        $this->as(Access::GUDANG);
        $this->put(route('admin.purchasing.settings.update'), ['po_approval_threshold' => 1, 'bill_tolerance_pct' => 1])->assertForbidden();

        $this->as(Access::DIREKTUR);
        $this->get(route('admin.purchasing.settings'))->assertInertia(fn (Assert $p) => $p->component('admin/purchasing/settings')->where('settings.po_approval_threshold', 10000000)->where('settings.bill_tolerance_pct', 2));
        $this->put(route('admin.purchasing.settings.update'), ['po_approval_threshold' => -1, 'bill_tolerance_pct' => 101])->assertSessionHasErrors(['po_approval_threshold', 'bill_tolerance_pct']);
        $this->put(route('admin.purchasing.settings.update'), ['po_approval_threshold' => 5000000, 'bill_tolerance_pct' => 5, 'terms' => '1. Syarat baru.'])->assertSessionHas('success');

        $this->assertEquals(5000000, PurchaseSettings::get('po_approval_threshold'));
        $this->assertEquals(5, PurchaseSettings::get('bill_tolerance_pct'));
        $this->assertSame('1. Syarat baru.', PurchaseSettings::get('terms'));
    }

    public function test_the_dashboard_and_menu_badges_show_what_waits_for_the_user(): void
    {
        Setting::put(['po_approval_threshold' => 1000], 'purchasing');
        $manager = $this->user(Access::MANAJER);
        $finance = $this->user(Access::KEUANGAN);
        $order = $this->approvedOrder();
        $order->update(['status' => 'pending_approval']);
        $supplier = $this->supplier('PT B');
        $bill = $this->openBill($supplier, 1000, 'B-1');
        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 1000]);

        $this->actingAs($manager)->get(route('admin.dashboard'))->assertOk()->assertInertia(function (Assert $page) {
            $cards = collect(collect($page->toArray()['props']['sections'])->firstWhere('title', 'Pembelian dan utang')['cards'])->keyBy('label');
            $this->assertSame(1, $cards['Pesanan pembelian menunggu persetujuan Anda']['value']);
            $this->assertSame(1, $cards['Pembayaran menunggu persetujuan Anda']['value']);
            $this->assertSame('Rp 1.000', $cards['Utang usaha']['value']);
        });
        $badges = collect(Registry::nav($manager, Request::create('/admin')))->flatMap(fn ($g) => $g['items'])->pluck('badge', 'label');
        $this->assertSame(1, $badges['Pesanan Pembelian']);
        $this->assertSame(1, $badges['Pembayaran Pemasok']);

        $this->actingAs($this->user(Access::SALES))->get(route('admin.dashboard'))->assertInertia(fn (Assert $p) => $this->assertNull(collect($p->toArray()['props']['sections'])->firstWhere('title', 'Pembelian dan utang')));
    }

    public function test_reminders_link_to_the_new_screens(): void
    {
        $supplier = $this->supplier();
        $this->openBill($supplier, 100, 'R-1')->update(['due_date' => today()->addDay()]);
        $finance = $this->user(Access::KEUANGAN);

        $this->artisan('purchasing:remind')->assertSuccessful();

        $this->assertSame(route('admin.purchasing.supplier-bills.index'), $finance->notifications->first()->data['actions'][0]['url']);
    }
}
