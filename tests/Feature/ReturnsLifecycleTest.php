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
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\SalesServiceProvider;
use App\Domain\Sales\Support\DocumentPdf;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Retur: barang bernomor seri/batch, pembatalan, pemakaian dan pengembalian saldo kredit, dan PDF nota. */
class ReturnsLifecycleTest extends TestCase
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

    private function bank(): Account
    {
        return Account::where('code', '1100')->firstOrFail();
    }

    /**
     * Faktur atas pengiriman barang berpelacakan: serial = 2 unit (SN-1, SN-2), batch = 3 dari batch B1; harga Rp 1.000.000 + PPN 11%.
     *
     * @return array{0: Invoice, 1: Item, 2: Customer}
     */
    private function trackedInvoice(string $tracking): array
    {
        $customer = Customer::create(['name' => 'RS Maju', 'status' => 'active']);
        $item = Item::create(['sku' => 'TRK-1', 'name' => 'USG Seri', 'avg_cost' => 600000, 'sell_price' => 1000000, 'tracking' => $tracking]);
        $qty = $tracking === 'serial' ? 2 : 3;
        $order = SalesOrder::create(['customer_id' => $customer->id, 'status' => 'delivered']);
        $orderLine = $order->lines()->create(['item_id' => $item->id, 'description' => 'USG Seri', 'qty' => $qty, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11, 'qty_delivered' => $qty, 'qty_invoiced' => $qty]);
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => '2026-12-01', 'status' => 'shipped']);

        if ($tracking === 'serial') {
            foreach (['SN-1', 'SN-2'] as $no) {
                $serial = StockSerial::create(['item_id' => $item->id, 'serial_no' => $no, 'status' => 'in_stock', 'warehouse_id' => $this->warehouse()->id]);
                Stock::move($item, $this->warehouse()->id, 1, 'receipt', null, null, 600000, null, $serial->id);
                $serial->update(['status' => 'sold', 'customer_id' => $customer->id, 'delivered_on' => '2026-12-01', 'warranty_until' => '2027-12-01']);
                Stock::move($item, $this->warehouse()->id, -1, 'delivery', null, $delivery, 600000, null, $serial->id);
            }
        } else {
            $batch = StockBatch::create(['item_id' => $item->id, 'batch_no' => 'B1', 'expiry_date' => '2027-12-31']);
            Stock::move($item, $this->warehouse()->id, 3, 'receipt', null, null, 600000, $batch->id);
            Stock::move($item, $this->warehouse()->id, -3, 'delivery', null, $delivery, 600000, $batch->id);
        }

        $invoice = Invoice::create(['customer_id' => $customer->id, 'sales_order_id' => $order->id, 'delivery_order_id' => $delivery->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31']);
        $invoice->lines()->create(['sales_order_line_id' => $orderLine->id, 'description' => 'USG Seri', 'qty' => $qty, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        Ledger::invoice($invoice->refresh());

        return [$invoice->refresh(), $item, $customer];
    }

    public function test_serial_goods_return_by_serial_number_and_a_void_restores_the_serial_state(): void
    {
        [$invoice, $item] = $this->trackedInvoice('serial');
        $line = $invoice->lines()->firstOrFail();
        $by = $this->user();
        $wh = $this->warehouse()->id;

        // Harus tepat sebanyak jumlah retur, dan hanya unit yang dikirim lewat faktur ini ke pelanggan ini.
        foreach ([['SN-1', 'SN-2'], ['SN-9'], []] as $serials) {
            try {
                SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Uji', [$line->id => ['qty' => 1, 'restock' => true, 'serials' => $serials]], $wh, $by);
                $this->fail('Nomor seri yang salah seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(0, SalesReturn::count());
            }
        }

        $return = SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Cacat', [$line->id => ['qty' => 1, 'restock' => true, 'serials' => ['SN-1']]], $wh, $by);

        $serial = StockSerial::where('serial_no', 'SN-1')->firstOrFail();
        $this->assertSame(['in_stock', $wh, null, null], [$serial->status, $serial->warehouse_id, $serial->customer_id, $serial->delivered_on?->toDateString()]);
        $this->assertSame(1.0, $item->onHand());
        $this->assertSame([['no' => 'SN-1', 'delivered_on' => '2026-12-01', 'warranty_until' => '2027-12-01']], $return->lines()->firstOrFail()->serials);

        // Unit yang sudah kembali tidak bisa diretur lagi.
        try {
            SalesReturn::record($invoice->refresh(), CarbonImmutable::parse('2026-12-11'), 'Lagi', [$line->id => ['qty' => 1, 'restock' => true, 'serials' => ['SN-1']]], $wh, $by);
            $this->fail('Unit yang sudah kembali seharusnya ditolak.');
        } catch (DomainException) {
            $this->assertSame(1, SalesReturn::count());
        }

        $return->void('Salah catat', $by);
        $serial->refresh();
        $this->assertSame(['sold', null, '2026-12-01', '2027-12-01'], [$serial->status, $serial->warehouse_id, $serial->delivered_on?->toDateString(), $serial->warranty_until?->toDateString()]);
        $this->assertSame($invoice->customer_id, $serial->customer_id);
        $this->assertSame(0.0, $item->onHand());
    }

    public function test_batch_goods_return_to_a_delivered_batch_within_what_was_delivered(): void
    {
        [$invoice, $item] = $this->trackedInvoice('batch');
        $line = $invoice->lines()->firstOrFail();
        $batch = StockBatch::firstOrFail();
        $by = $this->user();
        $wh = $this->warehouse()->id;

        $this->actingAs($by)->get("/admin/sales-returns/create?invoice={$invoice->id}")->assertInertia(fn (Assert $p) => $p
            ->where('lines.0.tracking', 'batch')->where('lines.0.batch_options.0.value', (string) $batch->id)->where('lines.0.batch_options.0.max', 3));

        foreach ([['qty' => 2, 'restock' => true], ['qty' => 2, 'restock' => true, 'batch_id' => 999]] as $pick) {
            try {
                SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Uji', [$line->id => $pick], $wh, $by);
                $this->fail('Batch yang tidak valid seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(0, SalesReturn::count());
            }
        }

        SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Cacat', [$line->id => ['qty' => 2, 'restock' => true, 'batch_id' => $batch->id]], $wh, $by);
        $this->assertSame(2.0, $item->onHand($wh, $batch->id));

        // Sisa yang bisa dikembalikan dari batch itu tinggal 1.
        $this->expectException(DomainException::class);
        SalesReturn::record($invoice->refresh(), CarbonImmutable::parse('2026-12-11'), 'Lagi', [$line->id => ['qty' => 2, 'restock' => true, 'batch_id' => $batch->id]], $wh, $by);
    }

    public function test_voiding_a_sales_return_reverses_everything_and_is_refused_once_credit_is_used_or_the_stock_is_gone(): void
    {
        $by = $this->user();
        $invoice = $this->plainInvoice();
        $line = $invoice->lines()->firstOrFail();
        $item = Item::sole();

        $return = SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Cacat', [$line->id => ['qty' => 2, 'restock' => true]], $this->warehouse()->id, $by);
        $this->assertSame([7.0, 2220000.0, 3330000.0], [$item->onHand(), $invoice->refresh()->paid_total, $invoice->outstanding()]);

        $return->void('Salah catat', $by);

        $this->assertSame('void', $return->fresh()->status);
        $this->assertSame([5.0, 0.0, 5550000.0], [$item->onHand(), $invoice->refresh()->paid_total, $invoice->outstanding()]);
        $this->assertSame(0, $invoice->payments()->count());
        foreach (['4000' => 5000000.0, '2200' => 550000.0, '1200' => 5550000.0, '1300' => 0.0, '5000' => 0.0] as $code => $expected) {
            $this->assertSame($expected, $this->balance($code), "akun {$code}");
        }
        $this->assertSame([$line->id => 5.0], SalesReturn::returnable($invoice), 'retur yang dibatalkan tidak lagi menghitung');
        $this->assertSame(0.0, SalesReturn::customerCredit($invoice->customer_id));

        try {
            $return->void('Lagi', $by);
            $this->fail('Retur yang sudah dibatalkan tidak bisa dibatalkan lagi.');
        } catch (DomainException) {
            $this->assertSame(1, Journal::whereNotNull('reversal_of_id')->where('description', 'like', 'Pembalik%')->where('source_key', 'sales-return:'.$return->id.':void')->count());
        }

        // Stok yang masuk sudah keluar lagi (terjual): pembatalan ditolak dan tidak ada yang berubah setengah jalan.
        $second = SalesReturn::record($invoice->refresh(), CarbonImmutable::parse('2026-12-11'), 'Cacat', [$line->id => ['qty' => 2, 'restock' => true]], $this->warehouse()->id, $by);
        Stock::move($item, $this->warehouse()->id, -6, 'adjustment', $by, null, 600000);
        try {
            $second->void('Coba', $by);
            $this->fail('Stok yang sudah keluar seharusnya menolak pembatalan.');
        } catch (DomainException) {
            $this->assertSame('posted', $second->fresh()->status);
            $this->assertSame(2220000.0, $invoice->refresh()->paid_total);
        }
    }

    /** Faktur 5 unit tanpa pelacakan @ Rp 1.000.000 + PPN 11% dengan stok 5. */
    private function plainInvoice(string $customerName = 'RS Maju'): Invoice
    {
        $customer = Customer::firstOrCreate(['name' => $customerName], ['status' => 'active']);
        $item = Item::first() ?? Item::create(['sku' => 'USG-1', 'name' => 'USG', 'avg_cost' => 600000, 'sell_price' => 1000000]);
        Item::count() === 1 && $item->onHand() == 0 && Stock::move($item, $this->warehouse()->id, 5, 'receipt', null, null, 600000);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'status' => 'delivered']);
        $orderLine = $order->lines()->create(['item_id' => $item->id, 'description' => 'USG', 'qty' => 5, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11, 'qty_delivered' => 5, 'qty_invoiced' => 5]);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'sales_order_id' => $order->id, 'invoice_date' => '2026-12-01', 'due_date' => '2026-12-31']);
        $invoice->lines()->create(['sales_order_line_id' => $orderLine->id, 'description' => 'USG', 'qty' => 5, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        Ledger::invoice($invoice->refresh());

        return $invoice->refresh();
    }

    public function test_customer_credit_pays_another_invoice_and_can_be_refunded_and_blocks_voiding(): void
    {
        $by = $this->user();
        $first = $this->plainInvoice();
        $first->recordPayment(5550000, CarbonImmutable::parse('2026-12-05'), 'cash', null, $by);
        $return = SalesReturn::record($first, CarbonImmutable::parse('2026-12-10'), 'Salah kirim', [$first->lines()->firstOrFail()->id => ['qty' => 2]], null, $by);
        $this->assertSame([2220000.0, 2220000.0], [$return->deposit_total, $return->credit_remaining]);
        $this->assertSame(2220000.0, SalesReturn::customerCredit($first->customer_id));

        $second = $this->plainInvoice();
        $this->assertSame(5550000.0, $second->outstanding());

        foreach ([[3000000, 'Saldo kredit pelanggan'], [0, 'lebih dari nol']] as [$amount, $needle]) {
            try {
                SalesReturn::useCredit($second, $amount, CarbonImmutable::parse('2026-12-12'), $by);
                $this->fail('Pemakaian yang tidak valid seharusnya ditolak.');
            } catch (DomainException $e) {
                $this->assertStringContainsString($needle, $e->getMessage());
            }
        }

        SalesReturn::useCredit($second, 1000000, CarbonImmutable::parse('2026-12-12'), $by);
        $second->refresh();
        $this->assertSame([1000000.0, 4550000.0], [$second->paid_total, $second->outstanding()]);
        $this->assertSame('credit_use', $second->payments()->sole()->method);
        $this->assertSame(1220000.0, $return->fresh()->credit_remaining);
        $this->assertSame(1220000.0, $this->balance('2400'), 'saldo kredit di buku = sisa kredit');
        $journal = Journal::where('source_key', 'like', 'sales-credit-use:%')->sole();
        $this->assertSame($journal->lines->sum('debit'), $journal->lines->sum('credit'));

        // Sudah dipakai: tidak bisa dibatalkan. Sisanya dikembalikan sebagai uang.
        try {
            $return->fresh()->void('Coba', $by);
            $this->fail('Retur dengan saldo kredit terpakai tidak bisa dibatalkan.');
        } catch (DomainException) {
            $this->assertSame('posted', $return->fresh()->status);
        }
        foreach ([[2000000, $this->bank()], [100000, Account::where('code', '6500')->firstOrFail()]] as [$amount, $account]) {
            try {
                $return->fresh()->refund($amount, $account, CarbonImmutable::parse('2026-12-13'), $by);
                $this->fail('Pengembalian yang tidak valid seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(1220000.0, $return->fresh()->credit_remaining);
            }
        }
        $return->fresh()->refund(1220000, $this->bank(), CarbonImmutable::parse('2026-12-13'), $by);
        $this->assertSame(0.0, $return->fresh()->credit_remaining);
        $this->assertSame(0.0, $this->balance('2400'));
        $this->assertSame(-1220000.0, $this->balance('1100'), 'uang keluar dari bank');
        $this->assertSame(['invoice', 'refund'], $return->fresh()->creditUses->pluck('kind')->all());
    }

    public function test_purchase_returns_handle_serial_and_batch_stock_and_can_be_voided(): void
    {
        $by = $this->user(Access::GUDANG);
        $supplier = Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30]);
        $wh = $this->warehouse()->id;
        $serialItem = Item::create(['sku' => 'S-1', 'name' => 'USG Seri', 'avg_cost' => 1000000, 'tracking' => 'serial']);
        $batchItem = Item::create(['sku' => 'B-1', 'name' => 'Gel', 'avg_cost' => 1000000, 'tracking' => 'batch']);
        $batch = StockBatch::create(['item_id' => $batchItem->id, 'batch_no' => 'B1', 'expiry_date' => '2027-12-31']);
        foreach (['SN-1', 'SN-2'] as $no) {
            $serial = StockSerial::create(['item_id' => $serialItem->id, 'serial_no' => $no, 'status' => 'in_stock', 'warehouse_id' => $wh]);
            Stock::move($serialItem, $wh, 1, 'receipt', null, null, 1000000, null, $serial->id);
        }
        Stock::move($batchItem, $wh, 5, 'receipt', null, null, 1000000, $batch->id);

        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $wh, 'created_by' => $by->id]);
        foreach ([[$serialItem, 2], [$batchItem, 5]] as [$item, $qty]) {
            $order->lines()->create(['item_id' => $item->id, 'description' => $item->name, 'qty' => $qty, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11, 'qty_received' => $qty]);
        }
        $order->refresh()->update(['status' => 'received']);
        $bill = SupplierBill::fromOrder($order->refresh(), 'S-002', $by);
        $bill->post($by);
        $lines = $bill->refresh()->lines()->orderBy('id')->get();
        $date = CarbonImmutable::parse('2026-12-20');

        // Nomor seri harus ada di gudang itu; batch harus punya stok.
        foreach ([[$lines[0]->id => ['qty' => 1, 'restock' => true]], [$lines[0]->id => ['qty' => 1, 'restock' => true, 'serials' => ['SN-9']]], [$lines[1]->id => ['qty' => 9, 'restock' => true, 'batch_id' => $batch->id]]] as $selection) {
            try {
                PurchaseReturn::record($bill->refresh(), $date, 'Uji', $selection, $wh, $by);
                $this->fail('Retur yang tidak valid seharusnya ditolak.');
            } catch (DomainException) {
                $this->assertSame(0, PurchaseReturn::count());
            }
        }

        $return = PurchaseReturn::record($bill->refresh(), $date, 'Rusak', [
            $lines[0]->id => ['qty' => 1, 'restock' => true, 'serials' => ['SN-2']],
            $lines[1]->id => ['qty' => 2, 'restock' => true, 'batch_id' => $batch->id],
        ], $wh, $by);

        $this->assertSame('returned', StockSerial::where('serial_no', 'SN-2')->value('status'));
        $this->assertSame([1.0, 3.0], [$serialItem->onHand(), $batchItem->onHand($wh, $batch->id)]);
        $this->assertSame(3330000.0, $return->total, '3 unit × Rp 1.000.000 + PPN 11%');
        $this->assertSame(3330000.0, $return->applied_total);
        $journal = Journal::where('source_key', "purchase-return:{$return->id}")->firstOrFail();
        $this->assertSame($journal->lines->sum('debit'), $journal->lines->sum('credit'));

        $return->void('Salah catat', $by);
        $this->assertSame('in_stock', StockSerial::where('serial_no', 'SN-2')->value('status'));
        $this->assertSame([2.0, 5.0, 0.0], [$serialItem->onHand(), $batchItem->onHand($wh, $batch->id), $bill->refresh()->paid_total]);
        $this->assertSame([$lines[0]->id => 2.0, $lines[1]->id => 5.0], PurchaseReturn::returnable($bill));
    }

    public function test_purchase_credit_reduces_another_bill_and_can_be_received_back_as_cash(): void
    {
        $by = $this->user();
        $bill = $this->purchaseBill();
        $bill->update(['paid_total' => 10000000]); // sisa Rp 1,1 jt
        $return = PurchaseReturn::record($bill, CarbonImmutable::parse('2026-12-20'), 'Salah kirim', [$bill->lines()->firstOrFail()->id => ['qty' => 4, 'restock' => true]], $this->warehouse()->id, $by);
        $this->assertSame([1100000.0, 3340000.0, 3340000.0], [$return->applied_total, $return->receivable_total, $return->credit_remaining]);
        $this->assertSame(3340000.0, PurchaseReturn::supplierCredit($bill->supplier_id));

        $other = $this->purchaseBill($bill->supplier);
        $other->update(['bill_date' => '2026-12-20']);

        PurchaseReturn::useCredit($other, 2000000, CarbonImmutable::parse('2026-12-20'), $by);
        $this->assertSame([2000000.0, 9100000.0], [$other->refresh()->paid_total, $other->outstanding()]);
        $this->assertSame(1340000.0, $return->fresh()->credit_remaining);
        $this->assertSame(1340000.0, $this->balance('1420'));

        try {
            PurchaseReturn::useCredit($other, 5000000, CarbonImmutable::parse('2026-12-20'), $by);
            $this->fail('Melebihi piutang seharusnya ditolak.');
        } catch (DomainException) {
            $this->assertSame(1340000.0, $return->fresh()->credit_remaining);
        }
        try {
            $return->fresh()->void('Coba', $by);
            $this->fail('Piutang terpakai tidak bisa dibatalkan.');
        } catch (DomainException) {
            $this->assertSame('posted', $return->fresh()->status);
        }

        $return->fresh()->refund(1340000, $this->bank(), CarbonImmutable::parse('2026-12-20'), $by);
        $this->assertSame([0.0, 0.0, 1340000.0], [$return->fresh()->credit_remaining, $this->balance('1420'), $this->balance('1100')]);
    }

    /** Tagihan 10 unit @ Rp 1.000.000 + PPN 11% (Rp 11.100.000) dari pesanan yang sudah diterima semua. */
    private function purchaseBill(?Supplier $supplier = null): SupplierBill
    {
        $by = $this->user(Access::GUDANG);
        $supplier ??= Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30]);
        $item = Item::first() ?? Item::create(['sku' => 'TIP-1', 'name' => 'Tip USG', 'sell_price' => 1500000]);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $by->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);
        $order->refresh()->receive()->post($by);
        $bill = SupplierBill::fromOrder($order->refresh(), 'S-'.random_int(100, 999), $by);
        $bill->post($by);

        return $bill->refresh();
    }

    public function test_return_notes_render_as_pdf_documents_and_the_screens_void_refund_and_use_credit(): void
    {
        $invoice = $this->plainInvoice();
        $by = $this->user();
        $invoice->recordPayment(5550000, CarbonImmutable::parse('2026-12-05'), 'cash', null, $by);
        $return = SalesReturn::record($invoice, CarbonImmutable::parse('2026-12-10'), 'Cacat', [$invoice->lines()->firstOrFail()->id => ['qty' => 1]], null, $by);

        $html = DocumentPdf::html($return->refresh(), 'sales_return');
        $this->assertStringContainsString('NOTA KREDIT', $html);
        $this->assertStringContainsString($return->number, $html);
        $this->assertStringContainsString($invoice->number, $html);
        $this->assertStringContainsString('saldo kredit pelanggan', $html);
        $this->assertSame('Nota Kredit '.str_replace('/', '-', $return->number).'.pdf', DocumentPdf::filename($return, 'sales_return'));

        $this->actingAs($by);
        $this->get("/admin/documents/sales_return/{$return->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/admin/documents/purchase_return/{$return->id}/pdf")->assertNotFound();
        $this->get("/admin/sales-returns/{$return->id}")->assertInertia(fn (Assert $p) => $p
            ->where('abilities.void', true)->where('abilities.refund', true)->where('return.balance_left', 1110000)->where('return.status', 'posted'));
        $this->get("/admin/invoices/{$invoice->id}")->assertInertia(fn (Assert $p) => $p->where('credit_available', 1110000)->where('actions.use_credit', false)); // faktur sudah lunas

        // Layar: pengembalian dana, lalu batal ditolak karena saldo kredit tersentuh.
        $this->post("/admin/sales-returns/{$return->id}/refund", ['amount' => 110000, 'account_id' => $this->bank()->id, 'used_on' => '2026-12-12'])->assertSessionHasNoErrors();
        $this->assertSame(1000000.0, $return->fresh()->credit_remaining);
        $this->post("/admin/sales-returns/{$return->id}/void", ['reason' => 'Coba'])->assertSessionHas('error');
        $this->post("/admin/sales-returns/{$return->id}/refund", ['amount' => 100000, 'account_id' => Account::where('code', '6500')->value('id'), 'used_on' => '2026-12-12'])->assertSessionHasErrors('account_id');

        // Pakai saldo kredit ke faktur lain lewat layar.
        $other = $this->plainInvoice();
        $this->get("/admin/invoices/{$other->id}")->assertInertia(fn (Assert $p) => $p->where('actions.use_credit', true)->where('credit_available', 1000000));
        $this->post("/admin/invoices/{$other->id}/use-credit", ['amount' => 600000, 'used_on' => '2026-12-12'])->assertSessionHasNoErrors();
        $this->assertSame(4950000.0, $other->refresh()->outstanding());
        $this->post("/admin/invoices/{$other->id}/use-credit", ['amount' => 600000, 'used_on' => '2026-12-12'])->assertSessionHas('error');

        // Pembatalan lewat layar untuk retur yang masih utuh.
        $fresh = SalesReturn::record($other->refresh(), CarbonImmutable::parse('2026-12-12'), 'Cacat', [$other->lines()->firstOrFail()->id => ['qty' => 1]], null, $by);
        $this->post("/admin/sales-returns/{$fresh->id}/void", ['reason' => 'Salah catat'])->assertSessionHas('success');
        $this->assertSame('void', $fresh->fresh()->status);
        $this->get('/admin/sales-returns?filters[status]=void')->assertInertia(fn (Assert $p) => $p->has('table.data', 1));

        // Hanya pemegang faktur.kelola yang boleh mengubah.
        $this->actingAs($this->user(Access::SALES));
        $this->post("/admin/sales-returns/{$return->id}/void", ['reason' => 'x'])->assertForbidden();
        $this->post("/admin/invoices/{$other->id}/use-credit", ['amount' => 1, 'used_on' => '2026-12-12'])->assertForbidden();
    }

    public function test_purchase_return_pdf_and_screens(): void
    {
        $bill = $this->purchaseBill();
        $by = $this->user();
        $return = PurchaseReturn::record($bill, CarbonImmutable::parse('2026-12-20'), 'Rusak', [$bill->lines()->firstOrFail()->id => ['qty' => 2, 'restock' => true]], $this->warehouse()->id, $by);

        $html = DocumentPdf::html($return->refresh(), 'purchase_return');
        $this->assertStringContainsString('NOTA DEBIT', $html);
        $this->assertStringContainsString($bill->supplier_invoice_no, $html);

        $this->actingAs($by);
        $this->get("/admin/documents/purchase_return/{$return->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get("/admin/purchase-returns/{$return->id}")->assertInertia(fn (Assert $p) => $p->where('abilities.void', true)->where('abilities.refund', false)->where('return.status', 'posted'));
        $this->post("/admin/purchase-returns/{$return->id}/void", ['reason' => 'Salah catat'])->assertSessionHas('success');
        $this->assertSame('void', $return->fresh()->status);
        $this->get('/admin/purchase-returns')->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.status', 'void'));

        $this->actingAs($this->user(Access::TEKNISI));
        $this->get("/admin/purchase-returns/{$return->id}")->assertForbidden();
    }
}
