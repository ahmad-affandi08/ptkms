<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\SalesServiceProvider;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Retur penjualan (nota kredit) dan retur pembelian (nota debit): nilai, sisa tagihan, stok, dan jurnal. */
class ReturnsTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach ([AccountingServiceProvider::class, SalesServiceProvider::class, PurchasingServiceProvider::class] as $provider) {
            $this->app->register($provider);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role = Access::KEUANGAN): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    private function balance(string $code): float
    {
        return Reports::balance(Account::where('code', $code)->firstOrFail());
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::first() ?? Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
    }

    /** Faktur 5 unit @ Rp 1.000.000 + PPN 11% (Rp 5.550.000), harga pokok barang Rp 600.000, stok akhir 5. */
    private function invoice(string $tracking = 'none'): Invoice
    {
        $customer = Customer::create(['name' => 'RS Maju', 'status' => 'active']);
        $item = Item::create(['sku' => 'USG-1', 'name' => 'USG', 'avg_cost' => 600000, 'sell_price' => 1000000, 'tracking' => $tracking]);
        Stock::move($item, $this->warehouse()->id, 5, 'receipt', null, null, 600000);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'status' => 'delivered']);
        $orderLine = $order->lines()->create(['item_id' => $item->id, 'description' => 'USG', 'qty' => 5, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11, 'qty_delivered' => 5, 'qty_invoiced' => 5]);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'sales_order_id' => $order->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31']);
        $invoice->lines()->create(['sales_order_line_id' => $orderLine->id, 'description' => 'USG', 'qty' => 5, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        Ledger::invoice($invoice->refresh());

        return $invoice->refresh();
    }

    public function test_a_sales_return_reduces_the_invoice_restocks_and_reverses_revenue_vat_and_cost(): void
    {
        $by = $this->user();
        $invoice = $this->invoice();
        $line = $invoice->lines()->firstOrFail();

        $return = SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Barang cacat', [$line->id => ['qty' => 2, 'restock' => true]], $this->warehouse()->id, $by);

        $this->assertSame([2000000.0, 220000.0, 2220000.0], [$return->subtotal, $return->tax_total, $return->total]);
        $this->assertSame([2220000.0, 0.0], [$return->applied_total, $return->deposit_total]);
        $invoice->refresh();
        $this->assertSame([2220000.0, 3330000.0], [$invoice->paid_total, $invoice->outstanding()]);
        $this->assertSame('credit', $invoice->payments()->sole()->method);
        $this->assertSame(7.0, Item::sole()->onHand());
        $this->assertSame(3000000.0, $this->balance('4000'));     // 5 jt − 2 jt
        $this->assertSame(330000.0, $this->balance('2200'));      // 550 rb − 220 rb
        $this->assertSame(3330000.0, $this->balance('1200'));     // piutang tinggal sisa tagihan
        $this->assertSame(1200000.0, $this->balance('1300'));     // persediaan kembali 2 × 600 rb
        $this->assertSame(-1200000.0, $this->balance('5000'));    // HPP dibalik
        $journal = Journal::where('source_key', "sales-return:{$return->id}")->firstOrFail();
        $this->assertSame($journal->lines->sum('debit'), $journal->lines->sum('credit'));

        // Sisa yang bisa diretur berkurang; melebihinya ditolak, dan sisanya masih bisa diretur.
        $this->assertSame([$line->id => 3.0], SalesReturn::returnable($invoice));
        try {
            SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-11'), 'Lagi', [$line->id => ['qty' => 4]], null, $by);
            $this->fail('Retur melebihi sisa seharusnya ditolak.');
        } catch (DomainException) {
            $this->assertSame(1, SalesReturn::count());
        }
        SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-11'), 'Sisanya', [$line->id => ['qty' => 3]], null, $by);
        $this->assertSame([0.0], array_values(SalesReturn::returnable($invoice->refresh())));
        $this->assertSame(0.0, $invoice->outstanding());
    }

    public function test_a_return_above_the_remaining_balance_becomes_customer_credit_and_a_paid_invoice_is_not_voidable(): void
    {
        $by = $this->user();
        $invoice = $this->invoice();
        $invoice->recordPayment(5550000, CarbonImmutable::parse('2026-12-05'), 'cash', null, $by);

        $return = SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Salah kirim', [$invoice->lines()->firstOrFail()->id => ['qty' => 1]], null, $by);

        $this->assertSame([0.0, 1110000.0], [$return->applied_total, $return->deposit_total]);
        $this->assertSame(0, $invoice->payments()->where('method', 'credit')->count());
        $this->assertSame(1110000.0, $this->balance('2400'));
        $this->assertSame(5.0, Item::sole()->onHand(), 'tanpa restock, stok tidak berubah');

        $this->expectException(DomainException::class);
        $invoice->refresh()->void('coba');
    }

    public function test_serial_tracked_goods_cannot_be_restocked_and_dates_and_status_are_checked(): void
    {
        $by = $this->user();
        $invoice = $this->invoice('serial');
        $line = $invoice->lines()->firstOrFail();

        foreach ([
            [CarbonImmutable::parse('2026-12-10'), [$line->id => ['qty' => 1, 'restock' => true]]],  // bernomor seri tidak bisa dikembalikan ke stok
            [CarbonImmutable::parse('2026-11-30'), [$line->id => ['qty' => 1]]],                       // sebelum tanggal faktur
            [CarbonImmutable::parse('2027-01-10'), [$line->id => ['qty' => 1]]],                       // masa depan
            [CarbonImmutable::parse('2026-12-10'), [$line->id => ['qty' => 0]]],                       // tidak ada yang dipilih
        ] as [$date, $selection]) {
            try {
                SalesReturn::record($invoice, $date, 'Uji', $selection, $this->warehouse()->id, $by);
                $this->fail('Retur seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(0, SalesReturn::count());
            }
        }

        SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Hanya nilai', [$line->id => ['qty' => 1]], null, $by);
        $this->assertSame(1, SalesReturn::count());
    }

    /** Tagihan 10 unit @ Rp 1.000.000 + PPN 11% (Rp 11.100.000) dari pesanan yang sudah diterima semua. */
    private function bill(): SupplierBill
    {
        $by = $this->user(Access::GUDANG);
        $supplier = Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30]);
        $item = Item::create(['sku' => 'TIP-1', 'name' => 'Tip USG', 'sell_price' => 1500000]);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $by->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);
        $order->refresh()->receive()->post($by);
        $bill = SupplierBill::fromOrder($order->refresh(), 'S-001', $by);
        $bill->post($by);

        return $bill->refresh();
    }

    public function test_a_purchase_return_takes_stock_out_reduces_the_payable_and_credits_inventory_and_input_vat(): void
    {
        $bill = $this->bill();
        $line = $bill->lines()->firstOrFail();
        $this->assertSame(10.0, Item::sole()->onHand());

        $return = PurchaseReturn::record($bill, CarbonImmutable::parse('2026-12-20'), 'Rusak saat diterima', [$line->id => ['qty' => 4, 'restock' => true]], $this->warehouse()->id, $this->user());

        $this->assertSame([4000000.0, 440000.0, 4440000.0], [$return->subtotal, $return->tax_total, $return->total]);
        $this->assertSame([4440000.0, 0.0], [$return->applied_total, $return->receivable_total]);
        $this->assertSame(6660000.0, $bill->refresh()->outstanding());
        $this->assertSame(6.0, Item::sole()->onHand());
        $this->assertSame(6660000.0, $this->balance('2000'));     // utang tinggal sisa tagihan (saldo kredit)
        $this->assertSame(660000.0, $this->balance('1400'));      // PPN masukan 1,1 jt − 440 rb
        $this->assertSame(6000000.0, $this->balance('1300'));     // persediaan 10 jt − 4 jt
        $journal = Journal::where('source_key', "purchase-return:{$return->id}")->firstOrFail();
        $this->assertSame($journal->lines->sum('debit'), $journal->lines->sum('credit'));

        // Barang bergudang wajib keluar dari stok; stok yang kurang menolak retur.
        foreach ([[$line->id => ['qty' => 1]], [$line->id => ['qty' => 1, 'restock' => true]]] as $i => $selection) {
            try {
                PurchaseReturn::record($bill->refresh(), CarbonImmutable::parse('2026-12-20'), 'Uji', $selection, $i === 1 ? null : $this->warehouse()->id, $this->user());
                $this->fail('Retur seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(1, PurchaseReturn::count());
            }
        }
    }

    public function test_a_purchase_return_above_the_remaining_payable_becomes_a_supplier_receivable(): void
    {
        $bill = $this->bill();
        $bill->update(['paid_total' => 10000000]); // sisa tagihan Rp 1,1 jt

        $return = PurchaseReturn::record($bill, CarbonImmutable::parse('2026-12-20'), 'Salah kirim', [$bill->lines()->firstOrFail()->id => ['qty' => 4, 'restock' => true]], $this->warehouse()->id, $this->user());

        $this->assertSame([1100000.0, 3340000.0], [$return->applied_total, $return->receivable_total]);
        $this->assertSame(3340000.0, $this->balance('1420'));
        $this->assertSame(0.0, $bill->refresh()->outstanding());
    }

    public function test_the_screens_record_returns_and_guard_access(): void
    {
        $invoice = $this->invoice();
        $line = $invoice->lines()->firstOrFail();
        $this->actingAs($this->user());

        $this->get("/admin/sales-returns/create?invoice={$invoice->id}")->assertInertia(fn (Assert $p) => $p
            ->component('admin/sales/returns/create')->where('lines.0.returnable', 5)->where('lines.0.restockable', true)->where('document.outstanding', 5550000));
        $this->post('/admin/sales-returns', ['invoice_id' => $invoice->id, 'return_date' => '2026-12-10', 'reason' => 'Cacat', 'warehouse_id' => $this->warehouse()->id, 'lines' => [$line->id => ['qty' => 2, 'restock' => true]]])
            ->assertSessionHasNoErrors();
        $return = SalesReturn::sole();
        $this->get('/admin/sales-returns')->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.total', 2220000));
        $this->get("/admin/sales-returns/{$return->id}")->assertInertia(fn (Assert $p) => $p->where('return.number', $return->number)->has('lines', 1));
        $this->get("/admin/invoices/{$invoice->id}")->assertInertia(fn (Assert $p) => $p->where('actions.return', true)->has('returns', 1)->where('payments.0.receipt_url', null));
        $this->post('/admin/sales-returns', ['invoice_id' => $invoice->id, 'return_date' => '2026-12-10', 'reason' => '', 'lines' => [$line->id => ['qty' => 1]]])->assertSessionHasErrors('reason');

        // Tanpa faktur.kelola: boleh melihat (izin penjualan) tapi tidak boleh membuat.
        $this->actingAs($this->user(Access::SALES));
        $this->get("/admin/sales-returns/create?invoice={$invoice->id}")->assertForbidden();
        $this->post('/admin/sales-returns', ['invoice_id' => $invoice->id])->assertForbidden();
    }
}
