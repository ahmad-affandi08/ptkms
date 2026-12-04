<?php

namespace Tests\Feature;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Support\DocumentPdf;
use App\Filament\Pages\PayablesAging;
use App\Filament\Pages\PurchaseSettingsPage;
use App\Filament\Resources\PurchaseOrderResource;
use App\Filament\Resources\PurchaseOrderResource\Pages\CreatePurchaseOrder;
use App\Filament\Resources\PurchaseOrderResource\Pages\ListPurchaseOrders;
use App\Filament\Resources\PurchaseOrderResource\Pages\ViewPurchaseOrder;
use App\Filament\Resources\SupplierBillResource;
use App\Filament\Resources\SupplierBillResource\Pages\CreateSupplierBill;
use App\Filament\Resources\SupplierBillResource\Pages\ListSupplierBills;
use App\Filament\Resources\SupplierPaymentResource;
use App\Filament\Resources\SupplierPaymentResource\Pages\CreateSupplierPayment;
use App\Filament\Resources\SupplierPaymentResource\Pages\ViewSupplierPayment;
use App\Filament\Resources\SupplierResource\Pages\ManageSuppliers;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use Tests\TestCase;

class PurchasingTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function supplier(string $name = 'PT Medika Prima'): Supplier
    {
        return Supplier::create(['name' => $name, 'payment_terms_days' => 30]);
    }

    /** Pesanan 10 unit @ Rp 1.000.000 + PPN 11%, sudah disetujui. */
    private function approvedOrder(?Supplier $supplier = null, float $qty = 10, float $price = 1000000): PurchaseOrder
    {
        $wh = Warehouse::first() ?? Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
        $item = Item::first() ?? Item::create(['sku' => 'TIP-1', 'name' => 'Tip USG', 'sell_price' => 1500000, 'unit' => 'unit']);
        $order = PurchaseOrder::create(['supplier_id' => ($supplier ?? $this->supplier())->id, 'warehouse_id' => $wh->id, 'created_by' => $this->user(Access::GUDANG)->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => $qty, 'unit' => 'unit', 'unit_price' => $price, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);

        return $order->refresh();
    }

    private function receivePart(PurchaseOrder $order, float $qty, ?User $by = null): StockReceipt
    {
        $receipt = $order->receive();
        $receipt->lines()->update(['qty' => $qty]);
        $receipt->post($by ?? $this->user(Access::GUDANG));
        $order->refresh();

        return $receipt;
    }

    public function test_default_roles_split_buying_from_paying(): void
    {
        $buyer = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);

        $this->assertTrue($buyer->can('pembelian.kelola') && $buyer->can('pemasok.kelola'));
        $this->assertFalse($buyer->can('hutang.kelola') || $buyer->can('hutang.setujui'), 'yang memesan tidak mencatat atau membayar utang');
        $this->assertTrue($finance->can('hutang.kelola'));
        $this->assertFalse($finance->can('hutang.setujui') || $finance->can('pembelian.kelola'));
        $this->assertTrue($manager->can('hutang.setujui') && $manager->can('pembelian.setujui'));
    }

    public function test_orders_under_the_threshold_are_approved_at_once_and_larger_ones_need_someone_else(): void
    {
        Setting::put(['po_approval_threshold' => 5000000], 'purchasing');
        $buyer = $this->user(Access::GUDANG);
        $manager = $this->user(Access::MANAJER);
        $this->actingAs($buyer);

        $small = $this->approvedOrder(null, 1, 1000000);
        $small->update(['status' => 'draft']);
        $small->submit($buyer);
        $this->assertSame('approved', $small->fresh()->status);

        $big = $this->approvedOrder(null, 10, 1000000);
        $big->update(['status' => 'draft', 'created_by' => $buyer->id]);
        $big->submit($buyer);
        $this->assertSame('pending_approval', $big->fresh()->status);
        $this->assertCount(1, $manager->notifications);

        try {
            $big->fresh()->approve($buyer);
            $this->fail('pembuat tanpa wewenang tidak boleh menyetujui');
        } catch (DomainException) {
        }
        $big->fresh()->approve($manager);
        $this->assertSame('approved', $big->fresh()->status);
        $this->assertSame($manager->id, $big->fresh()->approved_by);
    }

    public function test_a_director_who_raised_the_order_cannot_approve_it_after_the_fact_but_it_is_approved_when_they_submit(): void
    {
        Setting::put(['po_approval_threshold' => 1000], 'purchasing');
        $director = $this->user(Access::DIREKTUR);
        $this->actingAs($director);
        $order = $this->approvedOrder();
        $order->update(['status' => 'draft', 'created_by' => $director->id]);

        $order->submit($director);

        $this->assertSame('approved', $order->fresh()->status);
        $this->assertSame($director->id, $order->fresh()->approved_by);
    }

    public function test_receiving_follows_the_order_and_cannot_exceed_it(): void
    {
        $order = $this->approvedOrder();
        $item = Item::first();

        $first = $order->receive();
        $this->assertSame(10.0, (float) $first->lines()->first()->qty);
        $this->assertSame(1000000.0, (float) $first->lines()->first()->unit_cost);
        $this->assertSame('/GR/', substr($first->number, 3, 4));
        try {
            $order->receive();
            $this->fail('satu draf penerimaan per pesanan');
        } catch (DomainException $e) {
            $this->assertStringContainsString('Masih ada penerimaan barang berstatus draf', $e->getMessage());
        }

        $first->lines()->update(['qty' => 4]);
        $first->post($this->user(Access::GUDANG));
        $order->refresh();
        $this->assertSame('partial', $order->status);
        $this->assertSame(4.0, $item->onHand());

        $second = $order->receive();
        $this->assertSame(6.0, (float) $second->lines()->first()->qty, 'hanya sisa pesanan');
        $second->lines()->update(['qty' => 7]);
        try {
            $second->post($this->user(Access::GUDANG));
            $this->fail('melebihi pesanan harus ditolak');
        } catch (DomainException $e) {
            $this->assertStringContainsString('melebihi sisa pesanan', $e->getMessage());
        }
        $this->assertSame(4.0, $item->onHand(), 'penerimaan yang gagal tidak menambah stok');
        $second->lines()->update(['qty' => 6]);
        $second->post($this->user(Access::GUDANG));
        $this->assertSame('received', $order->fresh()->status);
        $this->assertSame(10.0, $item->onHand());
    }

    public function test_a_partly_received_order_can_be_closed_and_a_received_one_cannot_be_cancelled(): void
    {
        $order = $this->approvedOrder();
        $this->receivePart($order, 3);

        try {
            $order->cancel();
            $this->fail('sudah ada barang diterima');
        } catch (DomainException) {
        }
        $order->close();
        $this->assertSame('closed', $order->fresh()->status);
    }

    public function test_bills_are_matched_to_what_was_received_and_overbilling_is_refused(): void
    {
        $order = $this->approvedOrder();
        $this->receivePart($order, 4);
        $finance = $this->user(Access::KEUANGAN);

        $bill = SupplierBill::fromOrder($order, 'INV-001', $finance);
        $this->assertSame(4.0, (float) $bill->lines()->first()->qty, 'hanya yang sudah diterima');
        $this->assertSame(4440000.0, $bill->total, '4 x 1 jt + PPN 11%');

        $bill->lines()->update(['qty' => 5]);
        try {
            $bill->refresh()->post($finance);
            $this->fail('menagih lebih dari yang diterima harus ditolak');
        } catch (DomainException $e) {
            $this->assertStringContainsString('baru 4', $e->getMessage());
        }

        $bill->lines()->update(['qty' => 4]);
        $bill->refresh()->post($finance);
        $this->assertSame('open', $bill->status);
        $this->assertSame(0.0, $bill->variance);
        $this->assertSame(4.0, (float) $order->lines()->first()->qty_billed);

        try {
            SupplierBill::fromOrder($order->refresh(), 'INV-002', $finance);
            $this->fail('semua yang diterima sudah ditagih');
        } catch (DomainException) {
        }
    }

    public function test_a_price_difference_beyond_tolerance_holds_the_bill_until_another_person_releases_it(): void
    {
        $order = $this->approvedOrder();
        $this->receivePart($order, 10);
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);

        // Dalam toleransi 2%: 1.015.000 vs 1.000.000 = 1,5%.
        $ok = SupplierBill::fromOrder($order, 'INV-OK', $finance);
        $ok->lines()->update(['unit_price' => 1015000, 'qty' => 5]);
        $ok->refresh()->post($finance);
        $this->assertSame('open', $ok->status);

        $held = SupplierBill::fromOrder($order->refresh(), 'INV-HI', $finance);
        $held->lines()->update(['unit_price' => 1100000]);
        $held->refresh()->post($finance);
        $this->assertSame('hold', $held->status);
        $this->assertSame(500000.0, $held->variance, '5 x 100 rb');
        $this->assertStringContainsString('+10,0%', (string) $held->hold_reason);
        $this->assertCount(1, $manager->notifications);

        $this->assertFalse($held->canReleaseBy($finance), 'yang memposting tidak melepas sendiri');
        $this->assertTrue($held->canReleaseBy($manager));
        $held->release($manager, 'Harga naik disetujui pemasok');
        $this->assertSame('open', $held->fresh()->status);
    }

    public function test_the_same_supplier_invoice_number_cannot_be_recorded_twice_but_another_supplier_may_reuse_it(): void
    {
        $a = $this->supplier('PT A');
        $b = $this->supplier('PT B');
        SupplierBill::create(['supplier_id' => $a->id, 'supplier_invoice_no' => 'F-1']);

        try {
            SupplierBill::create(['supplier_id' => $a->id, 'supplier_invoice_no' => 'F-1']);
            $this->fail('nomor faktur ganda untuk pemasok yang sama harus ditolak database');
        } catch (QueryException) {
        }
        SupplierBill::create(['supplier_id' => $b->id, 'supplier_invoice_no' => 'F-1']);
        $this->assertSame(2, SupplierBill::count());
    }

    private function openBill(Supplier $supplier, float $amount, string $no, string $due = '+30 days'): SupplierBill
    {
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => $no, 'due_date' => Carbon::parse($due)]);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => $amount, 'tax_rate' => 0]);
        $bill->refresh()->post($this->user(Access::KEUANGAN));

        return $bill->refresh();
    }

    public function test_payments_need_a_second_person_and_settle_several_bills_at_once(): void
    {
        $supplier = $this->supplier();
        $one = $this->openBill($supplier, 1000000, 'A-1');
        $two = $this->openBill($supplier, 500000, 'A-2');
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);

        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $one->id, 'amount' => 1000000]);
        $payment->allocations()->create(['supplier_bill_id' => $two->id, 'amount' => 200000]);
        $payment->notifyApprovers();
        $this->assertSame(1200000.0, $payment->fresh()->amount);
        $this->assertCount(1, $manager->notifications);

        $this->assertFalse($payment->canDecideBy($finance));
        try {
            $payment->approve($finance);
            $this->fail('pembuat tidak menyetujui sendiri');
        } catch (DomainException) {
        }

        $payment->approve($manager);
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $one->fresh()->paymentStatus());
        $this->assertSame('partial', $two->fresh()->paymentStatus());
        $this->assertSame(300000.0, $two->fresh()->outstanding());

        try {
            $payment->approve($manager);
            $this->fail('tidak dibayar dua kali');
        } catch (DomainException) {
        }
        $this->assertSame(200000.0, $two->fresh()->paid_total);
    }

    public function test_payment_is_all_or_nothing_and_refuses_held_foreign_or_excess_bills(): void
    {
        $supplier = $this->supplier();
        $other = $this->supplier('PT Lain');
        $good = $this->openBill($supplier, 1000000, 'G-1');
        $foreign = $this->openBill($other, 1000000, 'F-1');
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);

        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $good->id, 'amount' => 1000000]);
        $payment->allocations()->create(['supplier_bill_id' => $foreign->id, 'amount' => 1]);
        try {
            $payment->approve($manager);
            $this->fail('tagihan pemasok lain harus ditolak');
        } catch (DomainException $e) {
            $this->assertStringContainsString('bukan milik pemasok ini', $e->getMessage());
        }
        $this->assertSame(0.0, $good->fresh()->paid_total, 'satu baris gagal: tidak ada yang terbayar');
        $this->assertSame('pending', $payment->fresh()->status);

        $payment->allocations()->where('supplier_bill_id', $foreign->id)->delete();
        $payment->allocations()->update(['amount' => 1500000]);
        try {
            $payment->approve($manager);
            $this->fail('melebihi sisa harus ditolak');
        } catch (DomainException $e) {
            $this->assertStringContainsString('melebihi sisa', $e->getMessage());
        }

        $good->update(['status' => 'hold']);
        $payment->allocations()->update(['amount' => 1000000]);
        $this->expectExceptionMessage('tidak terbuka');
        $payment->approve($manager);
    }

    public function test_a_bill_in_a_pending_payment_cannot_be_voided_and_voiding_returns_the_quantity_to_the_order(): void
    {
        $order = $this->approvedOrder();
        $this->receivePart($order, 10);
        $finance = $this->user(Access::KEUANGAN);
        $bill = SupplierBill::fromOrder($order, 'V-1', $finance);
        $bill->post($finance);

        $payment = SupplierPayment::create(['supplier_id' => $order->supplier_id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 1000]);
        try {
            $bill->refresh()->void('salah catat');
            $this->fail('ada pengajuan pembayaran');
        } catch (DomainException $e) {
            $this->assertStringContainsString('pengajuan pembayaran', $e->getMessage());
        }

        $payment->cancel($finance, 'ganti rencana');
        $bill->refresh()->void('salah catat');
        $this->assertSame('void', $bill->status);
        $this->assertSame(0.0, (float) $order->lines()->first()->fresh()->qty_billed);
        $this->assertSame(0.0, $bill->outstanding());
    }

    public function test_payables_aging_buckets_open_and_held_bills_by_supplier(): void
    {
        $a = $this->supplier('PT A');
        $b = $this->supplier('PT B');
        $this->openBill($a, 100, 'C-1', '+5 days');
        $this->openBill($a, 200, 'D-1', '-10 days');
        $this->openBill($b, 400, 'E-1', '-100 days');
        $this->openBill($b, 800, 'F-1', '-45 days')->update(['status' => 'hold']);

        $rows = collect(PayablesAging::rows())->keyBy('name');
        $this->assertSame(100.0, $rows['PT A']['current']);
        $this->assertSame(200.0, $rows['PT A']['d30']);
        $this->assertSame(400.0, $rows['PT B']['over']);
        $this->assertSame(800.0, $rows['PT B']['d60'], 'tagihan ditahan tetap kewajiban');
        $this->assertSame(1200.0, $rows['PT B']['total']);
    }

    public function test_the_purchase_order_pdf_html_renders_and_the_route_is_guarded(): void
    {
        $order = $this->approvedOrder();
        $html = DocumentPdf::html($order);
        $this->assertStringContainsString('PESANAN PEMBELIAN', $html);
        $this->assertStringContainsString($order->number, $html);
        $this->assertStringContainsString('PT Medika Prima', $html);

        $this->actingAs($this->user(Access::SALES))->get(route('documents.pdf', ['type' => 'purchase', 'id' => $order->id]))->assertForbidden();
    }

    public function test_the_screens_work_end_to_end_for_the_roles_that_use_them(): void
    {
        $buyer = $this->user(Access::GUDANG);
        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $wh = Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
        $item = Item::create(['sku' => 'TIP-1', 'name' => 'Tip USG', 'sell_price' => 1500000, 'unit' => 'unit']);

        $this->actingAs($buyer);
        Livewire::test(ManageSuppliers::class)->callAction('create', ['name' => 'PT Medika Prima', 'payment_terms_days' => 14, 'bank_account' => '123-456'])->assertHasNoActionErrors();
        Livewire::test(ManageSuppliers::class)->callAction('create', ['name' => 'pt medika  prima', 'payment_terms_days' => 14])->assertHasActionErrors(['name']);
        $supplier = Supplier::firstOrFail();
        $this->assertSame('123-456', $supplier->bank_account);
        $this->assertNotSame('123-456', $supplier->getRawOriginal('bank_account'), 'rekening tersimpan terenkripsi');

        Livewire::test(CreatePurchaseOrder::class)->fillForm([
            'supplier_id' => $supplier->id, 'warehouse_id' => $wh->id,
            'lines' => [['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 500000, 'discount_pct' => 0, 'tax_rate' => 11]],
        ])->call('create')->assertHasNoFormErrors();
        $order = PurchaseOrder::firstOrFail();
        $this->assertSame(1110000.0, $order->total);
        $this->assertSame($buyer->id, $order->created_by);
        Livewire::test(ListPurchaseOrders::class)->assertCanSeeTableRecords([$order]);

        Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->callAction('submit')->assertHasNoActionErrors();
        $this->assertSame('approved', $order->fresh()->status, 'di bawah batas persetujuan');
        Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->callAction('receive')->assertHasNoActionErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->assertSame($order->id, $receipt->purchase_order_id);
        $receipt->post($buyer);
        $this->assertSame('received', $order->fresh()->status);

        $this->actingAs($finance);
        Livewire::test(ViewPurchaseOrder::class, ['record' => $order->id])->callAction('bill', ['supplier_invoice_no' => 'INV-77'])->assertHasNoActionErrors();
        $bill = SupplierBill::firstOrFail();
        $bill->post($finance);
        Livewire::test(CreateSupplierBill::class)->fillForm([
            'supplier_id' => $supplier->id, 'supplier_invoice_no' => 'INV-77', 'lines' => [['description' => 'Ongkir', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 10000, 'tax_rate' => 0]],
        ])->call('create')->assertHasFormErrors(['supplier_invoice_no' => 'unique']);

        Livewire::test(CreateSupplierPayment::class)->fillForm([
            'supplier_id' => $supplier->id, 'method' => 'transfer', 'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => 99999999]],
        ])->call('create')->assertHasFormErrors();
        Livewire::test(CreateSupplierPayment::class)->fillForm([
            'supplier_id' => $supplier->id, 'method' => 'transfer', 'allocations' => [['supplier_bill_id' => $bill->id, 'amount' => $bill->total]],
        ])->call('create')->assertHasNoFormErrors();
        $payment = SupplierPayment::firstOrFail();
        $this->assertSame($bill->total, $payment->amount);
        $this->assertCount(1, $manager->notifications);

        $this->actingAs($manager);
        Livewire::test(ViewSupplierPayment::class, ['record' => $payment->id])->callAction('approve')->assertHasNoActionErrors();
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('paid', $bill->fresh()->paymentStatus());
    }

    public function test_the_screens_are_closed_to_roles_without_purchasing_rights(): void
    {
        $sales = $this->user(Access::SALES);
        $this->actingAs($sales);

        $this->assertFalse(PurchaseOrderResource::canAccess());
        $this->assertFalse(SupplierBillResource::canAccess());
        $this->assertFalse(SupplierPaymentResource::canAccess());
        $this->assertFalse(PayablesAging::canAccess());
        $this->assertFalse(PurchaseSettingsPage::canAccess());
        $this->get('/admin/purchase-orders')->assertForbidden();
    }

    public function test_the_list_filters_really_narrow_the_rows(): void
    {
        // Penjaga: parameter closure filter yang bernama selain $query tidak diisi Filament, sehingga filter diam-diam tidak bekerja.
        $supplier = $this->supplier();
        $fresh = $this->openBill($supplier, 100, 'N-1', '+10 days');
        $late = $this->openBill($supplier, 200, 'N-2', '-10 days');
        $paid = $this->openBill($supplier, 300, 'N-3', '+10 days');
        $paid->update(['paid_total' => 300]);
        $this->actingAs($this->user(Access::KEUANGAN));

        Livewire::test(ListSupplierBills::class)
            ->assertCanSeeTableRecords([$fresh, $late])->assertCanNotSeeTableRecords([$paid])
            ->filterTable('overdue')->assertCanSeeTableRecords([$late])->assertCanNotSeeTableRecords([$fresh]);
    }
}
