<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesOrder;
use App\Filament\Pages\Accounting\AccountingSettingsPage;
use App\Filament\Pages\Accounting\BalanceSheet;
use App\Filament\Pages\Accounting\GeneralLedger;
use App\Filament\Pages\Accounting\IncomeStatement;
use App\Filament\Pages\Accounting\Reconciliation;
use App\Filament\Pages\Accounting\TrialBalance;
use App\Filament\Resources\AccountResource;
use App\Filament\Resources\AccountResource\Pages\ManageAccounts;
use App\Filament\Resources\JournalResource;
use App\Filament\Resources\JournalResource\Pages\CreateJournal;
use App\Filament\Resources\JournalResource\Pages\ViewJournal;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class AccountingTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Chart::ensure();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function acc(string $key): Account
    {
        return AccountingSettings::account($key);
    }

    private function bal(string $key): float
    {
        return Reports::balance($this->acc($key));
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::firstOrCreate(['code' => 'GD1'], ['name' => 'Gudang Utama', 'is_default' => true]);
    }

    private function item(array $attributes = []): Item
    {
        return Item::firstOrCreate(['sku' => 'TIP-1'], ['name' => 'Tip USG', 'sell_price' => 1000000, 'unit' => 'unit', ...$attributes]);
    }

    private function receive(Item $item, float $qty, float $cost): StockReceipt
    {
        $receipt = StockReceipt::create(['number' => 'GR-'.uniqid(), 'warehouse_id' => $this->warehouse()->id, 'received_on' => today()]);
        $receipt->lines()->create(['item_id' => $item->id, 'qty' => $qty, 'unit_cost' => $cost]);
        $receipt->post($this->user(Access::GUDANG));

        return $receipt;
    }

    /** Barang dibeli 2 unit @ Rp 800.000, lalu 1 unit dijual Rp 1.000.000 + PPN 11%, dikirim dan difakturkan. */
    private function sale(): Invoice
    {
        $item = $this->item();
        $this->receive($item, 2, 800000);
        $customer = Customer::create(['name' => 'RS Harapan', 'status' => 'active', 'payment_terms_days' => 30]);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'order_date' => today()]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => 1, 'unit_price' => 1000000, 'tax_rate' => 11]);
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $order->lines()->first()->id, 'qty' => 1]);
        $delivery->ship($this->user(Access::GUDANG));

        return Invoice::fromDelivery($delivery->refresh(), $this->user(Access::KEUANGAN));
    }

    public function test_journals_must_balance_and_are_never_edited_or_deleted(): void
    {
        $cash = $this->acc('cash');
        $revenue = $this->acc('revenue');

        foreach ([
            'tidak seimbang' => [['account' => $cash, 'debit' => 100], ['account' => $revenue, 'credit' => 90]],
            'dua baris' => [['account' => $cash, 'debit' => 100]],
            'satu sisi' => [['account' => $cash, 'debit' => 100, 'credit' => 100], ['account' => $revenue, 'credit' => 0]],
            'negatif' => [['account' => $cash, 'debit' => -100], ['account' => $revenue, 'credit' => -100]],
        ] as $why => $lines) {
            try {
                Journal::record(today(), 'Uji', $lines);
                $this->fail("harus ditolak: $why");
            } catch (DomainException) {
            }
        }
        $this->assertSame(0, Journal::count());

        $journal = Journal::record(today(), 'Setoran modal', [['account' => $cash, 'debit' => 500], ['account' => $revenue, 'credit' => 500]]);
        $this->assertSame('001/JV/KMS/'.['', 'I', 'II', 'III', 'IV', 'V', 'VI', 'VII', 'VIII', 'IX', 'X', 'XI', 'XII'][today()->month].'/'.today()->year, $journal->number);

        foreach ([fn () => $journal->update(['description' => 'x']), fn () => $journal->delete(), fn () => $journal->lines()->first()->update(['debit' => 1]), fn () => $journal->lines()->first()->delete()] as $change) {
            try {
                $change();
                $this->fail('jurnal tidak boleh diubah');
            } catch (LogicException) {
            }
        }
    }

    public function test_a_closed_period_refuses_journals_and_documents_dated_inside_it(): void
    {
        Setting::put(['locked_until' => today()->subDay()->toDateString()], 'accounting');

        try {
            Journal::record(today()->subDays(3), 'Terlambat', [['account' => $this->acc('cash'), 'debit' => 1], ['account' => $this->acc('revenue'), 'credit' => 1]]);
            $this->fail('periode tertutup');
        } catch (DomainException $e) {
            $this->assertStringContainsString('sudah ditutup', $e->getMessage());
        }
        Journal::record(today(), 'Hari ini', [['account' => $this->acc('cash'), 'debit' => 1], ['account' => $this->acc('revenue'), 'credit' => 1]]);
        $this->assertSame(1, Journal::count());
    }

    public function test_a_sale_flows_into_the_ledger_and_the_books_balance(): void
    {
        $invoice = $this->sale();
        $this->assertSame(1110000.0, $invoice->total);

        // Penerimaan 2 x 800 rb, kirim 1 (harga pokok 800 rb), faktur 1 jt + PPN 110 rb.
        $this->assertSame(800000.0, $this->bal('inventory'));
        $this->assertSame(1600000.0, $this->bal('grni'));
        $this->assertSame(800000.0, $this->bal('cogs'));
        $this->assertSame(1110000.0, $this->bal('receivable'));
        $this->assertSame(1000000.0, $this->bal('revenue'));
        $this->assertSame(110000.0, $this->bal('vat_out'));

        $invoice->recordPayment(1110000, today(), 'transfer', 'TRX-1', $this->user(Access::KEUANGAN));
        $this->assertSame(0.0, $this->bal('receivable'));
        $this->assertSame(1110000.0, $this->bal('bank'));

    }

    public function test_cash_payments_go_to_cash_and_a_chosen_account_wins(): void
    {
        $invoice = $this->sale();
        $second = Account::create(['code' => '1110', 'name' => 'Bank Mandiri', 'type' => 'asset', 'is_bank' => true]);

        $invoice->recordPayment(110000, today(), 'cash', null, $this->user(Access::KEUANGAN));
        $invoice->recordPayment(500000, today(), 'transfer', null, $this->user(Access::KEUANGAN), $second->id);

        $this->assertSame(110000.0, $this->bal('cash'));
        $this->assertSame(500000.0, Reports::balance($second));
        $this->assertSame(0.0, $this->bal('bank'));
    }

    public function test_the_reports_agree_with_each_other(): void
    {
        $invoice = $this->sale();
        $invoice->recordPayment(1110000, today(), 'transfer', null, $this->user(Access::KEUANGAN));

        $income = Reports::incomeStatement(today()->startOfMonth(), today());
        $this->assertSame(1000000.0, collect($income['revenue'])->sum('amount'));
        $this->assertSame(200000.0, $income['gross'], 'penjualan 1 jt dikurangi harga pokok 800 rb');
        $this->assertSame(200000.0, $income['net']);

        $sheet = Reports::balanceSheet(today());
        $this->assertSame($sheet['assets'], round($sheet['liabilities'] + $sheet['equities'], 2), 'neraca seimbang');
        $this->assertSame(200000.0, $sheet['earnings']);

        $rows = Reports::trialBalance(today()->startOfMonth(), today());
        $this->assertEqualsWithDelta(array_sum(array_map(fn ($r) => max($r['closing'], 0), $rows)), array_sum(array_map(fn ($r) => max(-$r['closing'], 0), $rows)), 0.005);

        $ledger = Reports::ledger($this->acc('bank'), today()->startOfMonth(), today());
        $this->assertSame(0.0, $ledger['opening']);
        $this->assertSame(1110000.0, $ledger['closing']);
        $this->assertCount(1, $ledger['rows']);
    }

    public function test_opening_balance_excludes_earlier_days_from_the_period_movement(): void
    {
        Journal::record(today()->subMonths(2), 'Modal', [['account' => $this->acc('bank'), 'debit' => 1000], ['account' => Account::where('code', '3000')->firstOrFail(), 'credit' => 1000]]);
        Journal::record(today(), 'Biaya', [['account' => $this->acc('expense'), 'debit' => 100], ['account' => $this->acc('bank'), 'credit' => 100]]);

        $row = collect(Reports::trialBalance(today()->startOfMonth(), today()))->first(fn ($r) => $r['account']->code === '1100');
        $this->assertSame([1000.0, 0.0, 100.0, 900.0], [$row['opening'], $row['debit'], $row['credit'], $row['closing']]);
    }

    public function test_voiding_an_invoice_reverses_its_journal(): void
    {
        $invoice = $this->sale();
        $invoice->void('salah pelanggan');

        $this->assertSame(0.0, $this->bal('receivable'));
        $this->assertSame(0.0, $this->bal('revenue'));
        $this->assertSame(0.0, $this->bal('vat_out'));
        $this->assertSame(2, Journal::where('source_type', $invoice->getMorphClass())->count(), 'jurnal asli dan pembaliknya tetap ada');
        $this->assertSame(800000.0, $this->bal('cogs'), 'harga pokok barang yang sudah terkirim tidak ikut dibalik');
    }

    public function test_a_purchase_clears_goods_received_not_invoiced_and_books_the_price_difference(): void
    {
        $supplier = Supplier::create(['name' => 'PT Medika Prima']);
        $item = $this->item();
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $this->warehouse()->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Tip USG', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);

        $finance = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $receipt = $order->receive();
        $receipt->post($this->user(Access::GUDANG));
        $this->assertSame(10000000.0, $this->bal('inventory'));
        $this->assertSame(10000000.0, $this->bal('grni'));

        $bill = SupplierBill::fromOrder($order->refresh(), 'INV-9', $finance);
        $bill->lines->each->update(['unit_price' => 1100000]); // lewat model: total baris ikut dihitung ulang
        $bill->refresh()->post($finance);

        $this->assertSame('hold', $bill->status);
        $this->assertSame(0.0, $this->bal('grni'), 'barang diterima sudah ditagih');
        $this->assertSame(1000000.0, $this->bal('ppv'), '10 x 100 rb lebih mahal dari pesanan');
        $this->assertSame(1210000.0, $this->bal('vat_in'));
        $this->assertSame(12210000.0, $this->bal('payable'));

        $bill->release($manager, 'disetujui');
        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $finance->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 12210000]);
        $payment->approve($manager);

        $this->assertSame(0.0, $this->bal('payable'));
        $this->assertSame(-12210000.0, $this->bal('bank'));
        $sheet = Reports::balanceSheet(today());
        $this->assertEqualsWithDelta($sheet['assets'], $sheet['liabilities'] + $sheet['equities'], 0.005);
    }

    public function test_a_direct_bill_is_expensed_to_the_chosen_account_and_voiding_reverses_it(): void
    {
        $supplier = Supplier::create(['name' => 'PT Sewa Gedung']);
        $rent = Account::where('code', '6100')->firstOrFail();
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => 'S-1']);
        $bill->lines()->create(['description' => 'Sewa kantor', 'qty' => 1, 'unit_price' => 5000000, 'tax_rate' => 11, 'account_id' => $rent->id]);
        $bill->lines()->create(['description' => 'Air', 'qty' => 1, 'unit_price' => 100000, 'tax_rate' => 0]);
        $bill->refresh()->post($this->user(Access::KEUANGAN));

        $this->assertSame(5000000.0, Reports::balance($rent));
        $this->assertSame(100000.0, $this->bal('expense'), 'tanpa akun: beban bawaan');
        $this->assertSame(5650000.0, $this->bal('payable'));

        $bill->refresh()->void('salah catat');
        $this->assertSame(0.0, $this->bal('payable'));
        $this->assertSame(0.0, Reports::balance($rent));
    }

    public function test_a_signed_voucher_is_expensed_by_account_number_and_paid_from_the_bank(): void
    {
        $voucher = FinanceVoucher::factory()->withItem(250000)->create(['status' => 'signed', 'voucher_date' => today()]);
        $voucher->items()->first()->update(['acc_no' => '6100']);
        $voucher->items()->create(['acc_no' => 'TIDAK-ADA', 'account_name' => 'Lain', 'description' => 'x', 'amount' => 50000]);
        $voucher->refreshTotal();

        Ledger::voucher($voucher->refresh());

        $this->assertSame(250000.0, Reports::balance(Account::where('code', '6100')->firstOrFail()));
        $this->assertSame(50000.0, $this->bal('expense'));
        $this->assertSame(-300000.0, $this->bal('bank'));
    }

    public function test_a_stock_adjustment_books_the_gain_or_loss_at_average_cost(): void
    {
        $item = $this->item(['avg_cost' => 0]);
        $this->receive($item, 5, 100000);
        $adjustment = StockAdjustment::create(['number' => 'ADJ-1', 'warehouse_id' => $this->warehouse()->id, 'adjusted_on' => today(), 'reason' => 'Rusak']);
        $adjustment->lines()->create(['item_id' => $item->id, 'qty_diff' => -2]);
        $adjustment->post($this->user(Access::GUDANG));

        $this->assertSame(300000.0, $this->bal('inventory'));
        $this->assertSame(200000.0, $this->bal('stock_diff'));
    }

    public function test_backfill_journals_old_documents_once_and_respects_the_start_date(): void
    {
        $invoice = Invoice::create(['customer_id' => Customer::create(['name' => 'RS Lama'])->id, 'invoice_date' => today()->subDays(40), 'due_date' => today(), 'tax_total' => 11, 'total' => 111, 'subtotal' => 100, 'status' => 'issued']);
        $recent = Invoice::create(['customer_id' => $invoice->customer_id, 'invoice_date' => today(), 'due_date' => today(), 'tax_total' => 0, 'total' => 50, 'subtotal' => 50, 'status' => 'issued']);
        $this->assertSame(0, Journal::count());

        Setting::put(['start_date' => today()->subDays(10)->toDateString()], 'accounting');
        $this->assertSame(['Faktur penjualan' => 1], Ledger::backfill(), 'faktur sebelum tanggal mulai dilewati');
        $this->assertSame([], Ledger::backfill(), 'aman diulang');
        $this->assertSame(50.0, $this->bal('receivable'));
        $this->assertNotNull(Journal::where('source_key', "invoice:{$recent->id}")->first());
        $this->assertNull(Journal::where('source_key', "invoice:{$invoice->id}")->first());
    }

    public function test_the_default_chart_is_installed_once_and_the_account_import_skips_known_codes(): void
    {
        Chart::ensure();
        $count = Account::count();
        Chart::ensure();
        $this->assertSame($count, Account::count());

        $this->actingAs($this->user(Access::KEUANGAN, 'akuntansi.pengaturan'));
        Livewire::test(ManageAccounts::class)->callAction('import', ['list' => "1-1500;Bank BCA;aset;kas\n6100;Sewa;beban\n9-9999;Lain;entah\n7-1000;Beban Bunga;beban"])->assertHasNoActionErrors();

        $this->assertSame('asset', Account::where('code', '1-1500')->value('type'));
        $this->assertTrue((bool) Account::where('code', '1-1500')->value('is_bank'));
        $this->assertSame('expense', Account::where('code', '7-1000')->value('type'));
        $this->assertNull(Account::where('code', '9-9999')->first(), 'jenis tidak dikenal dilewati');
        $this->assertSame($count + 2, Account::count());
    }

    public function test_a_manual_journal_is_validated_and_reversed_with_a_new_journal(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        $this->actingAs($finance);
        $bank = $this->acc('bank');
        $capital = Account::where('code', '3000')->firstOrFail();

        Livewire::test(CreateJournal::class)->fillForm(['date' => today()->toDateString(), 'description' => 'Salah', 'lines' => [
            ['account_id' => $bank->id, 'debit' => 100, 'credit' => 0], ['account_id' => $capital->id, 'debit' => 0, 'credit' => 90],
        ]])->call('create');
        $this->assertSame(0, Journal::count());

        Livewire::test(CreateJournal::class)->fillForm(['date' => today()->toDateString(), 'description' => 'Modal awal', 'lines' => [
            ['account_id' => $bank->id, 'debit' => 100, 'credit' => 0], ['account_id' => $capital->id, 'debit' => 0, 'credit' => 100],
        ]])->call('create')->assertHasNoFormErrors();
        $journal = Journal::firstOrFail();
        $this->assertSame(['manual', $finance->id], [$journal->kind, $journal->created_by]);

        Livewire::test(ViewJournal::class, ['record' => $journal->id])->assertSchemaStateSet(['description' => 'Modal awal'])->callAction('reverse', ['reason' => 'salah akun'])->assertHasNoActionErrors();
        $this->assertSame(2, Journal::count());
        $this->assertSame(0.0, Reports::balance($bank));
        $this->assertTrue($journal->fresh()->isReversed());
        $this->expectException(DomainException::class);
        $journal->fresh()->reverse('lagi');
    }

    public function test_the_report_pages_render_and_the_reconciliation_flags_unjournaled_documents(): void
    {
        $invoice = $this->sale();
        $manager = $this->user(Access::DIREKTUR);
        $this->actingAs($manager);

        Livewire::test(TrialBalance::class)->assertSuccessful()->assertSee('Piutang Usaha');
        Livewire::test(IncomeStatement::class)->assertSuccessful()->assertSee('Laba (rugi) bersih');
        Livewire::test(BalanceSheet::class)->assertSuccessful()->assertSee('Total aset');
        Livewire::test(GeneralLedger::class)->set('accountId', $this->acc('receivable')->id)->assertSuccessful()->assertSee('Saldo akhir');
        Livewire::test(Reconciliation::class)->assertSuccessful()->assertSee('Cocok');

        Invoice::create(['customer_id' => $invoice->customer_id, 'invoice_date' => today(), 'due_date' => today(), 'total' => 999, 'subtotal' => 999, 'status' => 'issued']);
        Livewire::test(Reconciliation::class)->assertSee('Faktur penjualan: 1')->callAction('backfill')->assertHasNoActionErrors();
        $this->assertSame(1, Journal::where('source_key', 'like', 'invoice:%')->count() - 1);
        Livewire::test(AccountingSettingsPage::class)->assertSuccessful();
    }

    public function test_access_follows_the_accounting_permissions(): void
    {
        $this->assertTrue($this->user(Access::KEUANGAN)->can('akuntansi.jurnal'));
        $this->assertFalse($this->user(Access::KEUANGAN)->can('akuntansi.pengaturan'));
        $this->assertTrue($this->user(Access::MANAJER)->can('akuntansi.lihat'));
        $this->assertFalse($this->user(Access::MANAJER)->can('akuntansi.jurnal'));

        $this->actingAs($this->user(Access::SALES));
        $this->assertFalse(TrialBalance::canAccess());
        $this->assertFalse(JournalResource::canAccess());
        $this->assertFalse(AccountResource::canAccess());
        $this->assertFalse(AccountingSettingsPage::canAccess());
        $this->get('/admin/journals')->assertForbidden();

        Carbon::setTestNow();
    }

    public function test_every_accounting_screen_opens_through_the_panel(): void
    {
        $invoice = $this->sale();
        $invoice->recordPayment(100000, today(), 'transfer', null, $this->user(Access::KEUANGAN));
        $this->actingAs($this->user(Access::DIREKTUR));

        foreach (['journals', 'journals/create', 'journals/'.Journal::first()->id, 'accounts', 'general-ledger', 'trial-balance', 'income-statement', 'balance-sheet', 'reconciliation', 'accounting-settings-page'] as $path) {
            $this->get("/admin/$path")->assertOk();
        }
        $this->get('/admin')->assertOk()->assertSee('Keuangan bulan ini');
    }
}
