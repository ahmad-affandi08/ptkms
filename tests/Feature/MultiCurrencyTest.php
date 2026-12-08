<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\ExchangeRate;
use App\Domain\Accounting\Models\FxRevaluation;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Accounting\Support\FxRevaluator;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Models\User;
use App\Support\Access;
use App\Support\Aging;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Mata uang asing: kurs, jurnal dalam rupiah, selisih kurs terealisasi, dan angka lintas mata uang. */
class MultiCurrencyTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
        $this->travelTo(CarbonImmutable::parse('2026-12-20 10:00:00', 'Asia/Jakarta'));
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => '2026-12-01', 'rate' => 15000]);
    }

    private function user(string $role = Access::KEUANGAN): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    private function balance(string $code, ?CarbonImmutable $asOf = null): float
    {
        return Reports::balance(Account::where('code', $code)->firstOrFail(), $asOf);
    }

    private function bank(): Account
    {
        return Account::where('code', '1100')->firstOrFail();
    }

    private function assertBalanced(Journal $journal): void
    {
        $this->assertSame(round($journal->lines->sum('debit'), 2), round($journal->lines->sum('credit'), 2), "jurnal {$journal->number} tidak seimbang");
    }

    public function test_rates_resolve_to_the_latest_rate_up_to_the_date_and_unknown_currencies_are_refused(): void
    {
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => '2026-12-10', 'rate' => 15500]);

        $this->assertSame(1.0, Fx::rate('IDR', CarbonImmutable::parse('2026-12-20')));
        $this->assertSame(15000.0, Fx::rate('USD', CarbonImmutable::parse('2026-12-09')));
        $this->assertSame(15500.0, Fx::rate('USD', CarbonImmutable::parse('2026-12-20')));
        $this->assertSame(15250.5, Fx::resolve('USD', CarbonImmutable::parse('2026-12-20'), '15250.5'));
        $this->assertSame(['USD' => 15500.0], Fx::latest());
        $this->assertSame(1500000.75, Fx::base(100.00005, 15000));

        foreach ([['USD', '2026-11-30'], ['EUR', '2026-12-20'], ['XXX', '2026-12-20']] as [$code, $date]) {
            try {
                Fx::rate($code, CarbonImmutable::parse($date));
                $this->fail("Kurs {$code} seharusnya ditolak.");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->expectException(DomainException::class);
        Fx::resolve('USD', CarbonImmutable::parse('2026-12-20'), '-5');
    }

    /** Pesanan USD 10 × 100 + PPN 11% = USD 1.110, kurs 15.000, disetujui dan diterima penuh; tagihan kurs 15.500. */
    private function usdPurchase(float $billRate = 15500): SupplierBill
    {
        $by = $this->user(Access::GUDANG);
        $supplier = Supplier::create(['name' => 'Global Medical Inc', 'payment_terms_days' => 30]);
        $item = Item::create(['sku' => 'IMP-1', 'name' => 'Probe Import', 'sell_price' => 30000000]);
        $wh = Warehouse::first() ?? Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $wh->id, 'created_by' => $by->id, 'currency' => 'USD', 'exchange_rate' => 15000]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Probe Import', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 100, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);
        $order->refresh()->receive()->post($by);
        $bill = SupplierBill::fromOrder($order->refresh(), 'INV-USD-1', $by);
        $bill->update(['exchange_rate' => $billRate]);
        $bill->post($by);

        return $bill->refresh();
    }

    public function test_a_usd_purchase_books_stock_at_the_order_rate_and_the_bill_at_its_own_rate_with_the_difference_as_fx(): void
    {
        $bill = $this->usdPurchase();

        $this->assertSame([1110.0, 'USD', 15500.0], [$bill->total, $bill->currency, $bill->exchange_rate]);
        $item = Item::sole();
        $this->assertSame(1500000.0, $item->avg_cost, 'USD 100 × kurs pesanan 15.000');
        $this->assertSame(15000000.0, $this->balance('1300'), 'persediaan = 10 × Rp 1.500.000');
        $this->assertSame(17205000.0, $this->balance('2000'), 'utang = USD 1.110 × kurs tagihan 15.500');
        $this->assertSame(1705000.0, $this->balance('1400'), 'PPN masukan = USD 110 × 15.500');
        $this->assertSame(500000.0, $this->balance('6910'), 'rugi kurs antara penerimaan (15.000) dan tagihan (15.500)');
        $this->assertSame(0.0, $this->balance('2100'), 'barang diterima belum ditagih lunas');
        $journal = Journal::where('source_key', "bill:{$bill->id}")->firstOrFail();
        $this->assertSame(17205000.0, $bill->outstandingBase());
        $this->assertBalanced($journal);
    }

    public function test_paying_a_usd_bill_books_realized_fx_and_partial_payments_keep_the_ledger_equal_to_the_subledger(): void
    {
        $bill = $this->usdPurchase();
        $creator = $this->user();
        $approver = User::factory()->withRole(Access::MANAJER)->create(['is_active' => true]);

        $pay = function (float $amount, float $rate) use ($bill, $creator, $approver) {
            $payment = SupplierPayment::create(['supplier_id' => $bill->supplier_id, 'paid_on' => '2026-12-18', 'method' => 'transfer', 'account_id' => $this->bank()->id, 'currency' => 'USD', 'exchange_rate' => $rate, 'created_by' => $creator->id]);
            $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => $amount]);
            $payment->refresh()->approve($approver);

            return $payment;
        };

        $pay(500, 15000);   // utang berkurang 500 × 15.500 = 7.750.000, bank keluar 7.500.000 → laba kurs 250.000
        $this->assertSame(9455000.0, $bill->refresh()->outstandingBase());
        $this->assertSame(9455000.0, $this->balance('2000'), 'buku besar = sisa tagihan USD 610 × 15.500');
        $this->assertSame(250000.0, $this->balance('4910'));
        $this->assertSame(-7500000.0, $this->balance('1100'));

        $pay(610, 15800);   // bank keluar 9.638.000 dibanding utang 9.455.000 → rugi kurs 183.000
        $this->assertSame([0.0, 0.0], [$bill->refresh()->outstanding(), $this->balance('2000')]);
        $this->assertSame(183000.0, $this->balance('6910') - 500000.0);
        $this->assertSame(-17138000.0, $this->balance('1100'));
        foreach (Journal::where('source_key', 'like', 'sup-pay:%')->get() as $journal) {
            $this->assertBalanced($journal);
        }

        // Mata uang pembayaran harus sama dengan tagihannya.
        $mismatch = SupplierPayment::create(['supplier_id' => $bill->supplier_id, 'paid_on' => '2026-12-19', 'method' => 'transfer', 'currency' => 'IDR', 'exchange_rate' => 1, 'created_by' => $creator->id]);
        $this->assertSame('IDR', $mismatch->currency);
    }

    public function test_a_bill_must_use_the_currency_of_its_order(): void
    {
        $bill = $this->usdPurchase();
        $bill->update(['status' => 'draft', 'currency' => 'IDR', 'exchange_rate' => 1]);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Mata uang tagihan harus sama dengan pesanan');
        $bill->post($this->user());
    }

    public function test_foreign_orders_are_checked_against_the_approval_threshold_in_rupiah(): void
    {
        $supplier = Supplier::create(['name' => 'Global Medical Inc', 'payment_terms_days' => 30]);
        $wh = Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
        $item = Item::create(['sku' => 'IMP-1', 'name' => 'Probe', 'sell_price' => 1]);
        $make = function (string $currency, float $rate, float $price) use ($supplier, $wh, $item) {
            $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $wh->id, 'currency' => $currency, 'exchange_rate' => $rate]);
            $order->lines()->create(['item_id' => $item->id, 'description' => 'Probe', 'qty' => 1, 'unit' => 'unit', 'unit_price' => $price, 'tax_rate' => 0]);

            return $order->refresh();
        };

        $this->assertFalse($make('USD', 15000, 500)->needsApproval(), 'USD 500 = Rp 7,5 jt, di bawah batas Rp 10 jt');
        $this->assertTrue($make('USD', 15000, 700)->needsApproval(), 'USD 700 = Rp 10,5 jt');
        $this->assertFalse($make('IDR', 1, 9000000)->needsApproval());
    }

    /** Faktur USD 200 + PPN 11% = USD 222 dengan kurs 15.000 (piutang Rp 3.330.000). */
    private function usdInvoice(): Invoice
    {
        $customer = Customer::create(['name' => 'Overseas Clinic', 'status' => 'active']);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'status' => 'delivered', 'currency' => 'USD', 'exchange_rate' => 15000]);
        $orderLine = $order->lines()->create(['description' => 'Jasa kalibrasi', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 100, 'tax_rate' => 11, 'qty_delivered' => 2, 'qty_invoiced' => 2]);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'sales_order_id' => $order->id, 'invoice_date' => '2026-12-05', 'due_date' => '2026-12-31', 'currency' => 'USD', 'exchange_rate' => 15000]);
        $invoice->lines()->create(['sales_order_line_id' => $orderLine->id, 'description' => 'Jasa kalibrasi', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 100, 'tax_rate' => 11]);
        Ledger::invoice($invoice->refresh());

        return $invoice->refresh();
    }

    public function test_a_usd_invoice_books_receivable_and_revenue_in_rupiah_and_a_payment_books_realized_fx(): void
    {
        $by = $this->user();
        $invoice = $this->usdInvoice();

        $this->assertSame([222.0, 3330000.0, 3330000.0], [$invoice->total, $invoice->outstandingBase(), $this->balance('1200')]);
        $this->assertSame([3000000.0, 330000.0], [$this->balance('4000'), $this->balance('2200')]);
        $this->assertBalanced(Journal::where('source_key', "invoice:{$invoice->id}")->firstOrFail());

        $invoice->recordPayment(100, CarbonImmutable::parse('2026-12-15'), 'transfer', null, $by, $this->bank()->id, 15200);
        $invoice->refresh();
        $this->assertSame([122.0, 15200.0], [$invoice->outstanding(), $invoice->payments()->sole()->exchange_rate]);
        $this->assertSame(1830000.0, $this->balance('1200'), 'piutang berkurang USD 100 × 15.000 dari Rp 3.330.000');
        $this->assertSame(1520000.0, $this->balance('1100'));
        $this->assertSame(20000.0, $this->balance('4910'), 'laba kurs: uang masuk 15.200 > nilai buku 15.000');

        // Tanpa kurs isian, kurs hari bayar dipakai; tanpa kurs sama sekali pembayaran ditolak.
        $invoice->recordPayment(22, CarbonImmutable::parse('2026-12-16'), 'transfer', null, $by, $this->bank()->id);
        $this->assertSame(15000.0, $invoice->payments()->reorder()->orderByDesc('id')->first()->exchange_rate);
        $this->expectException(DomainException::class);
        $invoice->refresh()->recordPayment(100, CarbonImmutable::parse('2026-11-01'), 'transfer', null, $by);
    }

    public function test_receivable_and_payable_aggregates_convert_each_document_by_its_own_rate(): void
    {
        $idr = Customer::create(['name' => 'RS Lokal', 'status' => 'active']);
        $order = SalesOrder::create(['customer_id' => $idr->id, 'status' => 'delivered']);
        $line = $order->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 0, 'qty_delivered' => 1, 'qty_invoiced' => 1]);
        $local = Invoice::create(['customer_id' => $idr->id, 'sales_order_id' => $order->id, 'invoice_date' => '2026-12-05', 'due_date' => '2026-12-31']);
        $local->lines()->create(['sales_order_line_id' => $line->id, 'description' => 'Jasa', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 0]);
        $usd = $this->usdInvoice();

        $this->assertSame(1000000.0, $idr->outstanding());
        $this->assertSame(3330000.0, $usd->customer->outstanding());
        $this->assertSame(1000000.0, $local->refresh()->outstandingBase());

        $rows = Aging::rows(Invoice::open()->with('customer')->get(), fn (Invoice $i) => [$i->customer_id, $i->customer->name]);
        $this->assertSame([3330000.0, 1000000.0], array_column($rows, 'total'));
    }

    public function test_a_usd_purchase_return_and_its_credit_keep_every_journal_balanced(): void
    {
        $bill = $this->usdPurchase();
        $by = $this->user();
        $wh = Warehouse::first();
        $bill->update(['paid_total' => 1000]); // sisa USD 110

        $return = PurchaseReturn::record($bill, CarbonImmutable::parse('2026-12-20'), 'Rusak', [$bill->lines()->firstOrFail()->id => ['qty' => 4, 'restock' => true]], $wh->id, $by);

        $this->assertSame(['USD', 15500.0], [$return->currency, $return->exchange_rate]);
        $this->assertSame([110.0, 334.0, 444.0], [$return->applied_total, $return->receivable_total, $return->total]);
        $this->assertBalanced(Journal::where('source_key', "purchase-return:{$return->id}")->firstOrFail());
        $this->assertSame(334.0, PurchaseReturn::supplierCredit($bill->supplier_id, 'USD'));
        $this->assertSame(0.0, PurchaseReturn::supplierCredit($bill->supplier_id, 'IDR'));

        $return->refund(100, $this->bank(), CarbonImmutable::parse('2026-12-20'), $by, 15700);
        $this->assertSame(234.0, $return->fresh()->credit_remaining);
        foreach (Journal::where('source_key', 'like', 'purchase-credit-use:%')->get() as $journal) {
            $this->assertBalanced($journal);
        }
        $this->assertSame(1570000.0, $this->balance('1100'), 'USD 100 × 15.700 diterima');
    }

    public function test_revaluation_restates_open_foreign_payables_and_receivables_and_reverses_itself_the_next_day(): void
    {
        $by = $this->user();
        $bill = $this->usdPurchase(); // utang USD 1.110 @ 15.500 = Rp 17.205.000
        $invoice = $this->usdInvoice(); // piutang USD 222 @ 15.000 = Rp 3.330.000
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => '2026-12-20', 'rate' => 15800]);

        $plan = FxRevaluator::preview(CarbonImmutable::parse('2026-12-20'));
        $this->assertSame([2, 177600.0, 333000.0], [count($plan['rows']), $plan['receivable'], $plan['payable']]);

        $run = FxRevaluator::run(CarbonImmutable::parse('2026-12-20'), $by);
        $today = CarbonImmutable::parse('2026-12-20');
        $this->assertSame([17538000.0, 3507600.0], [$this->balance('2000', $today), $this->balance('1200', $today)], 'dinilai ulang pada kurs penutupan');
        $this->assertSame([0.0, 155400.0], [$this->balance('4920', $today), $this->balance('6920', $today)], 'selisih bersih: piutang +177.600, utang +333.000 = rugi 155.400');
        foreach ([$run->journal_id, $run->reversal_journal_id] as $id) {
            $this->assertBalanced(Journal::findOrFail($id));
        }
        $this->assertSame([17205000.0, 3330000.0], [$bill->outstandingBase(), $invoice->outstandingBase()], 'buku pembantu tetap pada kurs dokumen');

        // Besok jurnal baliknya berlaku: saldo kembali ke nilai dokumen.
        $tomorrow = CarbonImmutable::parse('2026-12-21');
        $this->assertSame([17205000.0, 3330000.0], [$this->balance('2000', $tomorrow), $this->balance('1200', $tomorrow)]);
        $this->assertSame([155400.0, 155400.0], [$this->balance('4920', $tomorrow), $this->balance('6920', $tomorrow)], 'rugi dan laba pembaliknya saling meniadakan di laba rugi');

        // Urutan: tidak boleh pada atau sebelum revaluasi terakhir; tanggal depan ditolak.
        foreach (['2026-12-20', '2026-12-10', '2026-12-25'] as $date) {
            try {
                FxRevaluator::run(CarbonImmutable::parse($date), $by);
                $this->fail("Revaluasi {$date} seharusnya ditolak.");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }

        // Dibatalkan pada hari yang sama: hari ini dan besok saldo sama dengan sebelum revaluasi.
        FxRevaluator::undo($run, $by);
        $this->assertDatabaseMissing('fx_revaluations', ['id' => $run->id]);
        foreach ([$today, $tomorrow] as $date) {
            $this->assertSame([17205000.0, 3330000.0, 0.0, 0.0], [$this->balance('2000', $date), $this->balance('1200', $date), $this->balance('4920', $date), $this->balance('6920', $date)]);
        }
        $this->assertSame([0.0, 0.0], [FxRevaluator::active()['receivable'], FxRevaluator::active()['payable']]);
    }

    public function test_a_revaluation_dated_today_keeps_the_book_check_in_balance(): void
    {
        $by = $this->user();
        $this->usdPurchase();
        $this->usdInvoice();
        ExchangeRate::create(['currency_code' => 'USD', 'rate_date' => '2026-12-20', 'rate' => 15900]);
        FxRevaluator::run(CarbonImmutable::parse('2026-12-20'), $by);

        $this->actingAs($by)->get(route('admin.accounting.reconciliation.index'))->assertOk()->assertInertia(fn ($page) => $page->where('checks', function ($checks) {
            foreach (collect($checks)->whereIn('label', ['Piutang usaha', 'Utang usaha']) as $check) {
                $this->assertEqualsWithDelta($check['ledger'], $check['subledger'], 0.01, $check['label']);
            }

            return true;
        }));
    }

    public function test_revaluation_needs_a_closing_rate_and_something_to_adjust(): void
    {
        $by = $this->user();
        $this->usdInvoice();

        foreach (['2026-11-30', '2026-12-10'] as $date) { // sebelum kurs pertama / kurs sama dengan dokumen (15.000)
            try {
                FxRevaluator::run(CarbonImmutable::parse($date), $by);
                $this->fail("Revaluasi {$date} seharusnya ditolak.");
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, FxRevaluation::count());
    }

    public function test_currency_and_revaluation_screens_follow_the_permission(): void
    {
        $finance = $this->user();
        $manager = $this->user(Access::MANAJER);
        $sales = $this->user(Access::SALES);

        $this->actingAs($finance)->get(route('admin.accounting.currencies.index'))->assertOk();
        $this->actingAs($finance)->get(route('admin.accounting.currencies.show', 'USD'))->assertOk();
        $this->actingAs($finance)->get(route('admin.accounting.currencies.show', 'IDR'))->assertNotFound();
        $this->actingAs($finance)->get(route('admin.accounting.fx-revaluation.index'))->assertOk();
        $this->actingAs($manager)->get(route('admin.accounting.currencies.index'))->assertOk();
        $this->actingAs($manager)->post(route('admin.accounting.currencies.rates.store', 'USD'), ['rate_date' => '2026-12-10', 'rate' => 15100])->assertForbidden();
        $this->actingAs($sales)->get(route('admin.accounting.currencies.index'))->assertForbidden();

        $this->actingAs($finance)->post(route('admin.accounting.currencies.rates.store', 'USD'), ['rate_date' => '2026-12-10', 'rate' => 15100])->assertSessionHasNoErrors();
        $this->actingAs($finance)->post(route('admin.accounting.currencies.rates.store', 'USD'), ['rate_date' => '2026-12-10', 'rate' => 15200]);
        $this->assertSame(15200.0, (float) ExchangeRate::where('currency_code', 'USD')->where('rate_date', '2026-12-10')->value('rate'));
        $this->actingAs($finance)->post(route('admin.accounting.currencies.rates.store', 'USD'), ['rate_date' => '2027-01-01', 'rate' => 15200])->assertSessionHasErrors('rate_date');
        $this->actingAs($finance)->post(route('admin.accounting.currencies.rates.store', 'IDR'), ['rate_date' => '2026-12-10', 'rate' => 1])->assertSessionHas('error');

        $this->actingAs($finance)->post(route('admin.accounting.currencies.store'), ['code' => 'chf', 'name' => 'Franc Swiss', 'symbol' => 'CHF'])->assertRedirect(route('admin.accounting.currencies.show', 'CHF'));
        $this->actingAs($finance)->post(route('admin.accounting.currencies.store'), ['code' => 'CHF', 'name' => 'Lagi', 'symbol' => 'CHF'])->assertSessionHas('error');
        $this->actingAs($finance)->put(route('admin.accounting.currencies.update', 'IDR'), ['name' => 'Rupiah', 'symbol' => 'Rp', 'is_active' => false])->assertSessionHas('error');
    }

    public function test_documents_validate_currency_and_rate_on_the_request(): void
    {
        $finance = $this->user(Access::DIREKTUR);
        $payload = ['customer_id' => Customer::create(['name' => 'RS Valas', 'status' => 'active'])->id, 'quote_date' => '2026-12-20', 'valid_until' => '2027-01-20', 'currency' => 'XXX',
            'lines' => [['description' => 'Jasa', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 100, 'discount_pct' => 0, 'tax_rate' => 11]]];

        $this->actingAs($finance)->post(route('admin.sales.quotations.store'), $payload)->assertSessionHasErrors('currency');
        $this->actingAs($finance)->post(route('admin.sales.quotations.store'), [...$payload, 'currency' => 'EUR'])->assertSessionHas('error'); // aktif, tetapi kursnya belum diisi
        $this->assertSame(0, Quotation::count());
        $this->actingAs($finance)->post(route('admin.sales.quotations.store'), [...$payload, 'currency' => 'USD', 'exchange_rate' => -1])->assertSessionHasErrors('exchange_rate');
        $this->actingAs($finance)->post(route('admin.sales.quotations.store'), [...$payload, 'currency' => 'USD', 'exchange_rate' => 15400]);
        $quotation = Quotation::latest('id')->firstOrFail();
        $this->assertSame(['USD', 15400.0, 111.0], [$quotation->currency, $quotation->exchange_rate, $quotation->total - 0.0]);

        $this->actingAs($finance)->post(route('admin.sales.quotations.store'), [...$payload, 'currency' => 'USD']);
        $this->assertSame(15000.0, Quotation::latest('id')->firstOrFail()->exchange_rate, 'tanpa isian: kurs tanggal dokumen');
    }
}
