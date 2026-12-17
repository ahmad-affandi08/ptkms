<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Vat;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesReturn;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Rekap PPN per masa pajak: faktur keluaran, tagihan masukan, selisih dengan buku besar, dan Excel. */
class VatReportTest extends TestCase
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
    }

    private function data(): void
    {
        $customer = Customer::create(['name' => 'RS Maju', 'npwp' => '01.234.567.8-901.000']);
        $supplier = Supplier::create(['name' => 'PT Alkes', 'npwp' => '09.876.543.2-109.000']);

        $make = fn (string $number, string $status, string $date, float $tax, ?string $faktur = null) => Invoice::unguarded(fn () => Invoice::create([
            'number' => $number, 'customer_id' => $customer->id, 'invoice_date' => $date, 'due_date' => $date, 'status' => $status, 'tax_invoice_no' => $faktur,
            'subtotal' => 1000000, 'tax_total' => $tax, 'total' => 1000000 + $tax,
        ]));
        $make('INV-1', 'issued', '2026-11-10', 110000, '010.000-26.00000001');
        $make('INV-2', 'issued', '2026-11-20', 220000); // tanpa nomor faktur pajak
        $make('INV-3', 'void', '2026-11-12', 110000);    // dibatalkan: tidak dihitung
        $make('INV-4', 'issued', '2026-12-02', 110000);  // masa lain
        $make('INV-5', 'issued', '2026-11-15', 0);       // tanpa PPN

        foreach ([['B-1', 'open', '2026-11-05', 55000], ['B-2', 'draft', '2026-11-06', 66000], ['B-3', 'hold', '2026-11-25', 11000]] as $i => [$number, $status, $date, $tax]) {
            SupplierBill::unguarded(fn () => SupplierBill::create([
                'number' => $number, 'supplier_invoice_no' => "S-$i", 'supplier_id' => $supplier->id, 'bill_date' => $date, 'due_date' => $date, 'status' => $status,
                'subtotal' => 500000, 'tax_total' => $tax, 'total' => 500000 + $tax, 'tax_invoice_no' => $i === 0 ? '010.000-26.00000099' : null,
            ]));
        }
    }

    public function test_the_month_lists_issued_taxed_invoices_and_posted_bills_with_the_vat_payable(): void
    {
        $this->data();

        $result = Vat::month(CarbonImmutable::parse('2026-11-15'));

        $this->assertSame(['INV-1', 'INV-2'], array_column($result['output'], 'number'));
        $this->assertSame(['B-1', 'B-3'], array_column($result['input'], 'number'));
        $this->assertSame(330000.0, $result['totals']['output_vat']);
        $this->assertSame(66000.0, $result['totals']['input_vat']);
        $this->assertSame(264000.0, $result['totals']['payable']);
        $this->assertSame(1000000.0, $result['output'][0]['base']);
        $this->assertSame(2, $result['missing_tax_invoice']); // INV-2 dan B-3 tanpa faktur pajak
        // Tanpa jurnal PPN, buku besar kosong: selisihnya sebesar rekap.
        $this->assertSame(-330000.0, $result['ledger']['output_diff']);
    }

    public function test_returns_reduce_the_vat_in_their_month_and_foreign_documents_count_in_rupiah(): void
    {
        $this->data();
        $invoice = Invoice::where('number', 'INV-1')->firstOrFail();
        $bill = SupplierBill::where('number', 'B-1')->firstOrFail();
        $return = fn (string $class, array $attributes) => $class::unguarded(fn () => $class::create($attributes + [
            'return_date' => '2026-11-28', 'reason' => 'Rusak', 'status' => 'posted', 'subtotal' => 200000, 'tax_total' => 22000, 'total' => 222000,
        ]));
        $return(SalesReturn::class, ['number' => 'RJ-1', 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id]);
        $return(SalesReturn::class, ['number' => 'RJ-2', 'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'status' => 'void']);
        $return(PurchaseReturn::class, ['number' => 'RB-1', 'supplier_bill_id' => $bill->id, 'supplier_id' => $bill->supplier_id, 'tax_total' => 5500, 'total' => 205500]);
        Invoice::unguarded(fn () => Invoice::create([
            'number' => 'INV-USD', 'customer_id' => $invoice->customer_id, 'invoice_date' => '2026-11-29', 'due_date' => '2026-11-29', 'status' => 'issued',
            'currency' => 'USD', 'exchange_rate' => 16000, 'subtotal' => 100, 'tax_total' => 11, 'total' => 111, 'tax_invoice_no' => '010.000-26.00000002',
        ]));

        $result = Vat::month(CarbonImmutable::parse('2026-11-15'));

        $this->assertSame(['INV-1', 'INV-2', 'RJ-1', 'INV-USD'], array_column($result['output'], 'number'));
        $this->assertSame([-200000.0, -22000.0, '010.000-26.00000001'], [$result['output'][2]['base'], $result['output'][2]['vat'], $result['output'][2]['tax_invoice_no']]);
        $this->assertSame([1600000.0, 176000.0], [$result['output'][3]['base'], $result['output'][3]['vat']]);
        $this->assertSame(330000.0 - 22000 + 176000, $result['totals']['output_vat']);
        $this->assertSame(66000.0 - 5500, $result['totals']['input_vat']);
        $this->assertSame(2, $result['missing_tax_invoice']); // retur tidak punya faktur pajak sendiri
    }

    public function test_a_document_voided_in_a_later_month_stays_in_its_month_and_the_void_is_a_negative_row_matching_the_ledger(): void
    {
        $customer = Customer::create(['name' => 'RS Maju']);
        $supplier = Supplier::create(['name' => 'PT Alkes']);
        $invoice = Invoice::unguarded(fn () => Invoice::create([
            'number' => 'INV-V', 'customer_id' => $customer->id, 'invoice_date' => '2026-10-10', 'due_date' => '2026-10-10', 'status' => 'issued', 'tax_invoice_no' => '010.000-26.00000003',
            'subtotal' => 1000000, 'tax_total' => 110000, 'total' => 1110000,
        ]));
        $bill = SupplierBill::unguarded(fn () => SupplierBill::create([
            'number' => 'B-V', 'supplier_invoice_no' => 'S-V', 'supplier_id' => $supplier->id, 'bill_date' => '2026-10-12', 'due_date' => '2026-10-12', 'status' => 'open',
            'subtotal' => 500000, 'tax_total' => 55000, 'total' => 555000,
        ]));
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => 500000, 'tax_rate' => 11, 'line_total' => 500000]);
        Ledger::invoice($invoice);
        Ledger::bill($bill);

        $this->travelTo('2026-11-05');
        $invoice->void('Salah ketik');
        $bill->void('Salah ketik');

        $october = Vat::month(CarbonImmutable::parse('2026-10-15'));
        $this->assertSame(['INV-V'], array_column($october['output'], 'number'));
        $this->assertSame(['B-V'], array_column($october['input'], 'number'));
        $this->assertSame([110000.0, 55000.0], [$october['totals']['output_vat'], $october['totals']['input_vat']]);
        $this->assertSame([0.0, 0.0], [$october['ledger']['output_diff'], $october['ledger']['input_diff']]);

        $november = Vat::month(CarbonImmutable::parse('2026-11-15'));
        $this->assertSame(['INV-V'], array_column($november['output'], 'number'));
        $this->assertSame([-1000000.0, -110000.0, '010.000-26.00000003', 'Pembatalan'], [$november['output'][0]['base'], $november['output'][0]['vat'], $november['output'][0]['tax_invoice_no'], $november['output'][0]['note']]);
        $this->assertSame([-55000.0], array_column($november['input'], 'vat'));
        $this->assertSame([-110000.0, -55000.0], [$november['totals']['output_vat'], $november['totals']['input_vat']]);
        $this->assertSame([0.0, 0.0], [$november['ledger']['output_diff'], $november['ledger']['input_diff']]);
        $this->assertSame(0, $november['missing_tax_invoice']);
    }

    public function test_the_screen_and_export_need_the_accounting_view_permission(): void
    {
        $this->data();

        $this->actingAs(User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]));
        $this->get('/admin/vat?month=2026-11')->assertInertia(fn (Assert $p) => $p->where('month', '2026-11')->has('output', 2)->has('input', 2)->where('totals.payable', 264000));
        $this->get('/admin/vat/export?month=2026-11&format=xlsx')->assertOk()->assertDownload();

        $this->actingAs(User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]));
        $this->get('/admin/vat')->assertForbidden();
    }
}
