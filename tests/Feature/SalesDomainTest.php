<?php

namespace Tests\Feature;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\SalesServiceProvider;
use App\Models\User;
use App\Support\Access;
use App\Support\DocumentNumber;
use App\Support\Money;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use LogicException;
use Tests\TestCase;

class SalesDomainTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Persetujuan penawaran mengirim notifikasi berisi tautan layar penjualan.
        $this->app->register(SalesServiceProvider::class);
        // Rute ditambahkan setelah aplikasi menyala (koordinator yang mendaftarkan provider di bootstrap): segarkan indeks nama rute.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function user(string $role = '', string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::firstOrCreate(['code' => 'GD1'], ['name' => 'Gudang Utama', 'is_default' => true]);
    }

    private function item(string $tracking = 'none', array $attributes = []): Item
    {
        static $n = 0;
        $n++;

        return Item::create(['sku' => "SKU-$n", 'name' => "Barang $n", 'tracking' => $tracking, 'sell_price' => 1000000, 'unit' => 'unit', ...$attributes]);
    }

    /** @param list<array<string, mixed>> $lines */
    private function receive(Item $item, array $lines, ?User $by = null): StockReceipt
    {
        $receipt = StockReceipt::create(['number' => 'GR-'.uniqid(), 'warehouse_id' => $this->warehouse()->id, 'received_on' => today()]);
        foreach ($lines as $line) {
            $receipt->lines()->create(['item_id' => $item->id, ...$line]);
        }
        $receipt->post($by ?? $this->user());

        return $receipt;
    }

    private function customer(array $attributes = []): Customer
    {
        return Customer::create(['name' => 'RS '.fake()->unique()->company(), 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 30, ...$attributes]);
    }

    /** @param list<array<string, mixed>> $lines */
    private function quote(Customer $customer, array $lines, ?User $owner = null): Quotation
    {
        $quote = Quotation::create(['customer_id' => $customer->id, 'owner_id' => ($owner ?? $this->user())->id, 'quote_date' => today()]);
        foreach ($lines as $line) {
            $quote->lines()->create(['qty' => 1, 'unit' => 'unit', 'tax_rate' => 0, 'discount_pct' => 0, ...$line]);
        }

        return $quote->refresh();
    }

    public function test_document_numbers_follow_the_indonesian_pattern_and_count_per_type_and_year(): void
    {
        Carbon::setTestNow('2026-12-02');

        $this->assertSame('001/QT/KMS/XII/2026', DocumentNumber::next('QT'));
        $this->assertSame('002/QT/KMS/XII/2026', DocumentNumber::next('QT'));
        $this->assertSame('001/SO/KMS/XII/2026', DocumentNumber::next('SO'));
        $this->assertSame('001/QT/KMS/I/2027', DocumentNumber::next('QT', Carbon::parse('2027-01-05')));
        Carbon::setTestNow();
    }

    public function test_amounts_are_spelled_out_in_indonesian(): void
    {
        $this->assertSame('nol rupiah', Money::words(0));
        $this->assertSame('seratus dua puluh lima ribu rupiah', Money::words(125000));
        $this->assertSame('satu juta rupiah', Money::words(1000000));
        $this->assertSame('dua juta lima ratus ribu rupiah', Money::words(2500000));
        $this->assertSame('seribu rupiah', Money::words(1000));
        $this->assertSame('sebelas ribu rupiah', Money::words(11000));
        $this->assertSame('Rp 1.250.000', Money::rp(1250000));
    }

    public function test_a_customer_name_is_a_duplicate_however_it_is_written(): void
    {
        $this->customer(['name' => 'RS. Abdi Waluyo']);

        $this->assertTrue(Customer::nameTaken('rs abdi waluyo'));
        $this->assertTrue(Customer::nameTaken('Rumah Sakit Abdi-Waluyo'));
        $this->assertFalse(Customer::nameTaken('RS Abdi Husada'));
        $this->assertTrue(str_starts_with(Customer::first()->code, 'CUST-'));
    }

    public function test_receiving_serial_and_batch_items_tracks_each_unit_and_the_average_cost(): void
    {
        $usg = $this->item('serial', ['warranty_months' => 12]);
        $this->receive($usg, [['qty' => 2, 'unit_cost' => 100, 'serials' => ['SN-1', 'SN-2']]]);
        $this->assertSame(2.0, $usg->onHand());
        $this->assertSame(2, StockSerial::where('item_id', $usg->id)->where('status', 'in_stock')->count());

        $this->receive($usg, [['qty' => 2, 'unit_cost' => 200, 'serials' => ['SN-3', 'SN-4']]]);
        $this->assertSame(150.0, $usg->fresh()->avg_cost, 'rata-rata bergerak (2x100 + 2x200) / 4');

        $reagent = $this->item('batch');
        $this->receive($reagent, [['qty' => 10, 'unit_cost' => 5, 'batch_no' => 'B1', 'expiry_date' => '2027-06-01']]);
        $this->assertSame(10.0, $reagent->onHand());
        $this->assertSame(1, $reagent->batches()->count());
    }

    public function test_a_bad_receipt_changes_nothing(): void
    {
        $usg = $this->item('serial');
        $this->receive($usg, [['qty' => 1, 'serials' => ['SN-1']]]);
        $batchItem = $this->item('batch');

        foreach ([
            [$usg, [['qty' => 2, 'serials' => ['SN-9']]], 'nomor seri berbeda'],
            [$usg, [['qty' => 1, 'serials' => ['SN-1']]], 'sudah terdaftar'],
            [$batchItem, [['qty' => 5]], 'nomor batch dan tanggal'],
            [$this->item('none', ['kind' => 'service']), [['qty' => 1]], 'jasa'],
        ] as [$item, $lines, $message]) {
            try {
                $this->receive($item, $lines);
                $this->fail("harus ditolak: $message");
            } catch (DomainException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }
        $this->assertSame(1.0, $usg->onHand());
        $this->assertSame(0.0, $batchItem->onHand());

        $posted = StockReceipt::first();
        $this->expectException(DomainException::class);
        $posted->post($this->user());
    }

    public function test_adjustments_correct_stock_but_never_below_zero_and_the_ledger_is_immutable(): void
    {
        $item = $this->item();
        $this->receive($item, [['qty' => 10, 'unit_cost' => 10]]);

        $adjust = StockAdjustment::create(['number' => 'ADJ-1', 'warehouse_id' => $this->warehouse()->id, 'adjusted_on' => today(), 'reason' => 'Opname Desember']);
        $adjust->lines()->create(['item_id' => $item->id, 'qty_diff' => -3]);
        $adjust->post($this->user());
        $this->assertSame(7.0, $item->onHand());

        $tooMuch = StockAdjustment::create(['number' => 'ADJ-2', 'warehouse_id' => $this->warehouse()->id, 'adjusted_on' => today(), 'reason' => 'Salah']);
        $tooMuch->lines()->create(['item_id' => $item->id, 'qty_diff' => -50]);
        try {
            $tooMuch->post($this->user());
            $this->fail('stok tidak boleh negatif');
        } catch (DomainException) {
        }
        $this->assertSame(7.0, $item->onHand());

        $this->expectException(LogicException::class);
        StockMovement::first()->delete();
    }

    public function test_discount_tiers_decide_who_must_approve(): void
    {
        $sales = $this->user(Access::SALES);
        $manager = $this->user(Access::MANAJER);
        $director = $this->user(Access::DIREKTUR);
        $customer = $this->customer();
        $item = $this->item('none', ['avg_cost' => 800000]);
        $line = fn (float $discount) => ['item_id' => $item->id, 'description' => 'USG', 'unit_price' => 1000000, 'discount_pct' => $discount, 'cost' => 800000];

        $small = $this->quote($customer, [$line(3)], $sales);
        $small->submit($sales);
        $this->assertSame(['approved', 'none'], [$small->status, $small->approval_level]);

        $medium = $this->quote($customer, [$line(8)], $sales);
        $medium->submit($sales);
        $this->assertSame(['pending_approval', 'manager'], [$medium->status, $medium->approval_level]);
        $this->assertFalse($medium->canDecideBy($sales));
        $medium->approve($manager, 'OK');
        $this->assertSame(['approved', $manager->id], [$medium->status, $medium->approved_by]);

        $big = $this->quote($customer, [$line(12)], $sales);
        $big->submit($sales);
        $this->assertSame('director', $big->approval_level);
        $this->assertFalse($big->canDecideBy($manager));
        $this->assertTrue($big->canDecideBy($director));

        // 19% diskon masih di bawah batas manajer? Tidak (10%), dan juga harga di bawah pokok (810rb vs 800rb tidak; 19% => 810.000 > 800.000).
        $below = $this->quote($customer, [['item_id' => $item->id, 'description' => 'USG', 'unit_price' => 790000, 'discount_pct' => 0, 'cost' => 800000]], $sales);
        $below->submit($sales);
        $this->assertSame('director', $below->approval_level, 'harga di bawah harga pokok butuh Direktur walau tanpa diskon');

        $own = $this->quote($customer, [$line(8)], $manager);
        $own->submit($manager);
        $this->assertSame('pending_approval', $own->status, 'manajer tidak menyetujui diskon penawarannya sendiri');
        $this->assertFalse($own->canDecideBy($manager));
        try {
            $own->approve($manager);
            $this->fail('Persetujuan sendiri harus ditolak.');
        } catch (DomainException $e) {
            $this->assertSame('Penawaran buatan sendiri harus disetujui orang lain.', $e->getMessage());
        }
        $own->approve($this->user(Access::MANAJER));
        $this->assertSame('approved', $own->status, 'manajer lain boleh menyetujuinya');

        $freeOwn = $this->quote($customer, [$line(12)], $director);
        $freeOwn->submit($director);
        $this->assertSame('approved', $freeOwn->status, 'diskon bebas boleh menyetujui sendiri');
    }

    public function test_totals_are_computed_from_lines_with_discount_and_ppn(): void
    {
        $quote = $this->quote($this->customer(), [
            ['description' => 'Alat', 'qty' => 2, 'unit_price' => 1000000, 'discount_pct' => 10, 'tax_rate' => 11],
            ['description' => 'Jasa instalasi', 'qty' => 1, 'unit_price' => 500000, 'tax_rate' => 0],
        ]);

        $this->assertSame(2500000.0, $quote->subtotal);
        $this->assertSame(200000.0, $quote->discount_total);
        $this->assertSame(198000.0, $quote->tax_total);      // 11% x 1.800.000
        $this->assertSame(2498000.0, $quote->total);          // 1.800.000 + 500.000 + 198.000
    }

    public function test_an_unapproved_quote_cannot_be_sent_and_an_accepted_one_becomes_one_order(): void
    {
        $sales = $this->user(Access::SALES);
        $customer = $this->customer(['credit_limit' => 5000000]);
        $quote = $this->quote($customer, [['description' => 'Alat', 'qty' => 1, 'unit_price' => 4000000, 'discount_pct' => 12]], $sales);
        $quote->submit($sales);

        try {
            $quote->markSent();
            $this->fail('belum disetujui');
        } catch (DomainException) {
        }

        $quote->approve($this->user(Access::DIREKTUR));
        $quote->markSent();
        $quote->accept();
        $order = $quote->toOrder($sales, 'PO/123/2026', Carbon::today());

        $this->assertSame('confirmed', $order->status);
        $this->assertSame(3520000.0, $order->total);
        $this->assertSame('PO/123/2026', $order->customer_po_no);
        $this->assertSame(1, $order->lines()->count());
        $this->assertStringContainsString('/SO/KMS/', $order->number);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('sudah dibuatkan pesanan');
        $quote->toOrder($sales);
    }

    public function test_the_credit_limit_counts_unpaid_invoices(): void
    {
        $customer = $this->customer(['credit_limit' => 5000000]);
        $this->assertNull(SalesOrder::creditProblem($customer, 4000000));

        Invoice::create(['customer_id' => $customer->id, 'due_date' => today()->addDays(30), 'subtotal' => 3000000, 'total' => 3000000]);
        $this->assertStringContainsString('Batas kredit', SalesOrder::creditProblem($customer, 4000000));
        $this->assertNull(SalesOrder::creditProblem($customer, 2000000));
        $this->assertNull(SalesOrder::creditProblem($this->customer(), 999999999), 'tanpa batas kredit');
    }

    /** Pesanan siap kirim: 2 USG bernomor seri + 10 reagen berbatch. */
    private function readyOrder(): array
    {
        $usg = $this->item('serial', ['warranty_months' => 12, 'avg_cost' => 800000]);
        $reagent = $this->item('batch');
        $this->receive($usg, [['qty' => 3, 'unit_cost' => 800000, 'serials' => ['U1', 'U2', 'U3']]]);
        $this->receive($reagent, [
            ['qty' => 6, 'unit_cost' => 5, 'batch_no' => 'LATE', 'expiry_date' => '2028-01-01'],
            ['qty' => 6, 'unit_cost' => 5, 'batch_no' => 'SOON', 'expiry_date' => '2027-01-01'],
        ]);

        $customer = $this->customer(['payment_terms_days' => 45]);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'order_date' => today()]);
        $order->lines()->create(['item_id' => $usg->id, 'description' => 'USG', 'qty' => 2, 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->lines()->create(['item_id' => $reagent->id, 'description' => 'Reagen', 'qty' => 10, 'unit_price' => 50000, 'tax_rate' => 11]);

        return [$order->refresh(), $usg, $reagent, $customer];
    }

    public function test_delivery_issues_serials_with_warranty_and_batches_first_expired_first_out(): void
    {
        Carbon::setTestNow('2026-12-02');
        [$order, $usg, $reagent, $customer] = $this->readyOrder();
        $lines = $order->lines;

        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[0]->id, 'item_id' => $usg->id, 'qty' => 2, 'serials' => ['U1', 'U3']]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[1]->id, 'item_id' => $reagent->id, 'qty' => 8]);
        $delivery->ship($this->user());

        $sold = StockSerial::where('serial_no', 'U1')->first();
        $this->assertSame(['sold', $customer->id, '2027-12-02'], [$sold->status, $sold->customer_id, $sold->warranty_until->toDateString()]);
        $this->assertSame('in_stock', StockSerial::where('serial_no', 'U2')->value('status'));
        $this->assertSame(1.0, $usg->onHand());
        // 8 reagen: 6 dari batch SOON (kedaluwarsa lebih dulu) + 2 dari LATE.
        $this->assertSame(0.0, $reagent->onHand(null, $reagent->batches()->where('batch_no', 'SOON')->value('id')));
        $this->assertSame(4.0, $reagent->onHand(null, $reagent->batches()->where('batch_no', 'LATE')->value('id')));
        $this->assertSame('partial', $order->fresh()->status, '2 reagen belum dikirim');

        // Pengiriman kedua melewati sisa pesanan ditolak, lalu sisanya diterima.
        $second = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $second->lines()->create(['sales_order_line_id' => $lines[1]->id, 'item_id' => $reagent->id, 'qty' => 5]);
        try {
            $second->ship($this->user());
            $this->fail('melebihi sisa');
        } catch (DomainException $e) {
            $this->assertStringContainsString('melebihi sisa', $e->getMessage());
        }
        $second->lines()->update(['qty' => 2]);
        $second->ship($this->user());
        $this->assertSame('delivered', $order->fresh()->status);
        Carbon::setTestNow();
    }

    public function test_a_failed_delivery_moves_no_stock_and_changes_no_order(): void
    {
        [$order, $usg, $reagent] = $this->readyOrder();
        $lines = $order->lines;

        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[1]->id, 'item_id' => $reagent->id, 'qty' => 10]);   // ok
        $delivery->lines()->create(['sales_order_line_id' => $lines[0]->id, 'item_id' => $usg->id, 'qty' => 2, 'serials' => ['U1', 'NOPE']]); // seri tidak ada

        try {
            $delivery->ship($this->user());
            $this->fail('harus gagal');
        } catch (DomainException $e) {
            $this->assertStringContainsString('NOPE', $e->getMessage());
        }

        $this->assertSame(12.0, $reagent->onHand(), 'reagen tidak jadi keluar');
        $this->assertSame('in_stock', StockSerial::where('serial_no', 'U1')->value('status'));
        $this->assertSame(['draft', 'confirmed'], [$delivery->fresh()->status, $order->fresh()->status]);
        $this->assertSame(0.0, (float) $order->lines()->sum('qty_delivered'));
    }

    public function test_invoice_from_delivery_payments_and_aging(): void
    {
        Carbon::setTestNow('2026-12-02');
        [$order, $usg, $reagent, $customer] = $this->readyOrder();
        $lines = $order->lines;
        $by = $this->user(Access::KEUANGAN);

        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[0]->id, 'item_id' => $usg->id, 'qty' => 2, 'serials' => ['U1', 'U2']]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[1]->id, 'item_id' => $reagent->id, 'qty' => 10]);
        $delivery->ship($by);

        $invoice = Invoice::fromDelivery($delivery->refresh(), $by);
        $this->assertSame('2027-01-16', $invoice->due_date->toDateString(), 'termin 45 hari');
        $this->assertSame(2500000.0, $invoice->subtotal);
        $this->assertSame(2775000.0, $invoice->total);          // + PPN 11%
        $this->assertSame('closed', $order->fresh()->status, 'semua terkirim dan tertagih');
        $this->assertSame(2775000.0, $customer->outstanding());

        try {
            Invoice::fromDelivery($delivery, $by);
            $this->fail('sudah difakturkan');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah difakturkan', $e->getMessage());
        }

        $invoice->recordPayment(1000000, today(), 'transfer', 'TRF-1', $by);
        $this->assertSame('partial', $invoice->fresh()->paymentStatus());
        $this->assertSame(1775000.0, $customer->outstanding());

        try {
            $invoice->recordPayment(2000000, today(), 'cash', null, $by);
            $this->fail('melebihi sisa');
        } catch (DomainException) {
        }
        try {
            $invoice->fresh()->void('Salah');
            $this->fail('sudah ada pembayaran');
        } catch (DomainException) {
        }

        $invoice->recordPayment(1775000, today(), 'transfer', 'TRF-2', $by);
        $this->assertSame('paid', $invoice->fresh()->paymentStatus());
        $this->assertSame(0.0, $customer->outstanding());
        Carbon::setTestNow();
    }

    public function test_voiding_an_unpaid_invoice_releases_the_goods_to_be_invoiced_again(): void
    {
        [$order, $usg, $reagent] = $this->readyOrder();
        $lines = $order->lines;
        $by = $this->user();
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $lines[1]->id, 'item_id' => $reagent->id, 'qty' => 10]);
        $delivery->ship($by);
        $invoice = Invoice::fromDelivery($delivery->refresh(), $by);

        $invoice->void('Harga salah');

        $this->assertSame('void', $invoice->fresh()->paymentStatus());
        $this->assertSame(0.0, (float) $lines[1]->fresh()->qty_invoiced);
        $again = Invoice::fromDelivery($delivery, $by);
        $this->assertSame(500000.0, $again->subtotal);
    }

    public function test_overdue_invoices_are_flagged(): void
    {
        $invoice = Invoice::create(['customer_id' => $this->customer()->id, 'invoice_date' => today()->subDays(60), 'due_date' => today()->subDays(10), 'total' => 1000, 'subtotal' => 1000]);

        $this->assertSame('overdue', $invoice->paymentStatus());
        $this->assertSame(1, Invoice::open()->count());
    }
}
