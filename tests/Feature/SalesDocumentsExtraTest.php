<?php

namespace Tests\Feature;

use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\SalesServiceProvider;
use App\Domain\Sales\Support\DocumentPdf;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Kwitansi pembayaran faktur dan BAST surat jalan: isi, kop hitam putih, akses, dan tautannya di halaman detail. */
class SalesDocumentsExtraTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(SalesServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->withoutVite();
        // Tanpa Chrome sungguhan: proses dipalsukan dan menulis berkas keluaran yang diminta.
        config(['services.chrome_path' => '/bin/chrome-palsu']);
        Process::fake(function (PendingProcess $process) {
            $target = collect((array) $process->command)->first(fn ($arg) => str_starts_with((string) $arg, '--print-to-pdf='));
            file_put_contents(substr((string) $target, strlen('--print-to-pdf=')), '%PDF-palsu');

            return Process::result('');
        });
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    /** @return array{0: User, 1: DeliveryOrder, 2: Invoice, 3: InvoicePayment} */
    private function documents(): array
    {
        $sales = $this->user(Access::SALES);
        $customer = Customer::create(['name' => 'RS Harapan Sehat', 'owner_id' => $sales->id, 'status' => 'active', 'address' => 'Jl. Melati 5, Bandung']);
        $item = Item::create(['sku' => 'USG-1', 'name' => 'USG 4D', 'tracking' => 'serial', 'sell_price' => 1000000]);
        $quote = Quotation::create(['customer_id' => $customer->id, 'owner_id' => $sales->id, 'status' => 'accepted']);
        $quote->lines()->create(['item_id' => $item->id, 'description' => 'USG 4D', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order = $quote->refresh()->toOrder($sales, 'PO-77');

        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true])->id, 'received_by' => 'Bu Rina']);
        $delivery->lines()->create(['sales_order_line_id' => $order->lines()->first()->id, 'qty' => 2, 'serials' => ['SN-AAA-1', 'SN-BBB-2']]);

        $invoice = Invoice::create(['sales_order_id' => $order->id, 'delivery_order_id' => $delivery->id, 'customer_id' => $customer->id, 'due_date' => today()->addDays(30)]);
        $invoice->lines()->create(['description' => 'USG 4D', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $invoice->refresh()->recordPayment(1000000, today(), 'transfer', 'TRF-9981', $this->user(Access::KEUANGAN));

        return [$sales, $delivery->refresh(), $invoice->refresh(), $invoice->payments()->firstOrFail()];
    }

    public function test_receipt_and_bast_render_on_every_letterhead_without_colour(): void
    {
        [, $delivery, $invoice, $payment] = $this->documents();
        $this->assertSame(sprintf('KW/%s/%05d', today()->format('Y'), $payment->id), $payment->number);
        $this->assertSame(1220000.0, $payment->balanceAfter(), 'faktur 2.220.000 (2 x 1 juta + PPN 11%) dikurangi bayaran 1 juta');

        foreach (['klasik', 'resmi', 'berbingkai', 'minimal'] as $template) {
            Setting::put([...Setting::get(), 'pdf_template' => $template, 'company_name' => 'PT Uji Kop']);
            $receipt = DocumentPdf::html($payment);
            $bast = DocumentPdf::html($delivery, 'bast');

            foreach ([$receipt, $bast] as $html) {
                $this->assertStringContainsString('class="lh lh-'.$template.'"', $html);
                $this->assertStringContainsString('PT Uji Kop', $html);
                $this->assertStringContainsString('RS Harapan Sehat', $html);
                $this->assertDoesNotMatchRegularExpression('/#(b83336|e06a1a|367a2f|c4500f|f3f1ee)/i', $html, 'dokumen cetak hitam putih');
            }
            foreach (['KWITANSI', $payment->number, 'satu juta rupiah', 'Rp 1.000.000', $invoice->number, 'PO-77', 'TRF-9981', 'Rp 1.220.000', 'Tempel materai bila diperlukan'] as $text) {
                $this->assertStringContainsString($text, $receipt);
            }
            foreach (['BERITA ACARA SERAH TERIMA', 'BAST/'.$delivery->number, 'SN-AAA-1, SN-BBB-2', 'PIHAK PERTAMA', 'PIHAK KEDUA', 'Bu Rina', 'Uji fungsi', 'baik dan lengkap'] as $text) {
                $this->assertStringContainsString($text, $bast);
            }
        }
        $this->assertSame('Kwitansi KW-'.today()->format('Y').'-'.sprintf('%05d', $payment->id).'.pdf', DocumentPdf::filename($payment, 'receipt'));
        $this->assertSame('BAST '.str_replace('/', '-', $delivery->number).'.pdf', DocumentPdf::filename($delivery, 'bast'));
    }

    public function test_the_pdf_routes_follow_the_access_of_the_invoice_and_the_delivery_order(): void
    {
        [$sales, $delivery, , $payment] = $this->documents();
        $receipt = route('documents.pdf', ['type' => 'receipt', 'id' => $payment->id]);
        $bast = route('documents.pdf', ['type' => 'bast', 'id' => $delivery->id]);

        // Kwitansi mengikuti akses faktur (keuangan/pemegang penjualan.lihat-semua); sales biasa tidak membuka faktur.
        $finance = $this->user(Access::KEUANGAN);
        $this->actingAs($finance)->get($receipt)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->actingAs($sales)->get($receipt)->assertForbidden();

        // BAST mengikuti akses surat jalan: sales pemilik dan keuangan boleh, sales lain 404, teknisi 403.
        foreach ([$sales, $finance] as $user) {
            $this->actingAs($user)->get($bast)->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
        $this->actingAs($this->user(Access::SALES))->get($bast)->assertNotFound();
        $this->actingAs($this->user(Access::TEKNISI));
        $this->get($receipt)->assertForbidden();
        $this->get($bast)->assertForbidden();
    }

    public function test_the_detail_pages_link_to_the_receipt_and_the_bast(): void
    {
        [, $delivery, $invoice, $payment] = $this->documents();

        $this->actingAs($this->user(Access::KEUANGAN))->get(route('admin.sales.invoices.show', $invoice))->assertInertia(fn (Assert $page) => $page
            ->where('payments.0.receipt_url', route('documents.pdf', ['type' => 'receipt', 'id' => $payment->id])));
        $this->get(route('admin.sales.delivery-orders.show', $delivery))->assertInertia(fn (Assert $page) => $page
            ->where('urls.bast', route('documents.pdf', ['type' => 'bast', 'id' => $delivery->id])));
    }

    public function test_a_stale_copy_of_an_invoice_cannot_overpay_it(): void
    {
        [, , $invoice] = $this->documents();
        $staleA = Invoice::findOrFail($invoice->id);
        $staleB = Invoice::findOrFail($invoice->id);
        $finance = $this->user(Access::KEUANGAN);

        $staleA->recordPayment(1220000, today(), 'transfer', 'TRF-2', $finance);

        // Salinan kedua dibaca sebelum pembayaran pertama (paid_total basi 1 juta): sisa sebenarnya sudah nol.
        $this->expectException(\DomainException::class);
        try {
            $staleB->recordPayment(1220000, today(), 'transfer', 'TRF-3', $finance);
        } finally {
            $this->assertSame(2, $invoice->payments()->count());
            $this->assertEquals(2220000.0, (float) $invoice->fresh()->paid_total);
        }
    }

    public function test_a_stale_copy_cannot_void_an_invoice_that_has_been_paid(): void
    {
        [, , $invoice] = $this->documents();
        $stale = Invoice::findOrFail($invoice->id);
        $stale->paid_total = 0; // salinan basi: belum tahu ada pembayaran

        $this->expectException(\DomainException::class);
        try {
            $stale->void('salah input');
        } finally {
            $this->assertSame('issued', $invoice->fresh()->status);
        }
    }
}
