<?php

namespace App\Domain\Sales\Support;

use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesReturn;
use App\Models\Setting;
use App\Support\ChromePdf;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\File;

/** Penawaran, surat jalan (dan BAST-nya), faktur (dan kwitansi pembayarannya), dan pesanan pembelian dalam PDF A4 (Chrome headless, seperti laporan servis). */
final class DocumentPdf
{
    public const TYPES = ['quotation' => Quotation::class, 'delivery' => DeliveryOrder::class, 'invoice' => Invoice::class, 'receipt' => InvoicePayment::class, 'bast' => DeliveryOrder::class, 'purchase' => PurchaseOrder::class,
        'sales_return' => SalesReturn::class, 'purchase_return' => PurchaseReturn::class];

    /** $type 'bast' memilih BAST untuk surat jalan; model yang sama dengan jenis 'delivery'. */
    public static function filename(Model $doc, ?string $type = null): string
    {
        $label = match (true) {
            $type === 'bast' => 'BAST',
            $doc instanceof InvoicePayment => 'Kwitansi',
            $doc instanceof Quotation => 'Penawaran',
            $doc instanceof DeliveryOrder => 'Surat Jalan',
            $doc instanceof PurchaseOrder => 'Pesanan Pembelian',
            $doc instanceof SalesReturn => 'Nota Kredit',
            $doc instanceof PurchaseReturn => 'Nota Debit',
            default => 'Faktur',
        };

        return $label.' '.str_replace('/', '-', (string) $doc->getAttribute('number')).'.pdf';
    }

    public static function html(Model $doc, ?string $type = null): string
    {
        $company = Setting::get();
        [$view, $title, $meta] = match (true) {
            $type === 'bast' && $doc instanceof DeliveryOrder => ['pdf.bast', 'BERITA ACARA SERAH TERIMA', [
                'No.' => 'BAST/'.$doc->number, 'Tanggal' => $doc->delivery_date->translatedFormat('d F Y'), 'No. PO' => $doc->order->customer_po_no,
            ]],
            $doc instanceof InvoicePayment => ['pdf.receipt', 'KWITANSI', [
                'No.' => $doc->number, 'Tanggal' => $doc->paid_on->translatedFormat('d F Y'),
            ]],
            $doc instanceof Quotation => ['pdf.quotation', 'PENAWARAN HARGA', [
                'No.' => $doc->number, 'Tanggal' => $doc->quote_date->translatedFormat('d F Y'), 'Berlaku s/d' => $doc->valid_until->translatedFormat('d F Y'),
            ]],
            $doc instanceof DeliveryOrder => ['pdf.delivery-order', 'SURAT JALAN', [
                'No.' => $doc->number, 'Tanggal' => $doc->delivery_date->translatedFormat('d F Y'),
            ]],
            $doc instanceof Invoice => ['pdf.invoice', 'FAKTUR PENJUALAN', [
                'No.' => $doc->number, 'Tanggal' => $doc->invoice_date->translatedFormat('d F Y'), 'Jatuh tempo' => $doc->due_date->translatedFormat('d F Y'), 'No. faktur pajak' => $doc->tax_invoice_no,
            ]],
            $doc instanceof PurchaseOrder => ['pdf.purchase-order', 'PESANAN PEMBELIAN', [
                'No.' => $doc->number, 'Tanggal' => $doc->order_date->translatedFormat('d F Y'), 'Perkiraan tiba' => $doc->expected_date?->translatedFormat('d F Y'),
            ]],
            $doc instanceof SalesReturn => ['pdf.sales-return', 'NOTA KREDIT (RETUR PENJUALAN)', [
                'No.' => $doc->number, 'Tanggal' => $doc->return_date->translatedFormat('d F Y'), 'Faktur' => $doc->invoice->number,
            ]],
            $doc instanceof PurchaseReturn => ['pdf.purchase-return', 'NOTA DEBIT (RETUR PEMBELIAN)', [
                'No.' => $doc->number, 'Tanggal' => $doc->return_date->translatedFormat('d F Y'), 'Tagihan' => $doc->bill->number, 'Faktur pemasok' => $doc->bill->supplier_invoice_no,
            ]],
            default => throw new \InvalidArgumentException('Jenis dokumen tidak dikenal.'),
        };

        return view($view, [
            'doc' => $doc, 'title' => $title, 'meta' => $meta, 'company' => $company, 'payment' => SalesSettings::get('payment_info'),
            'logo' => 'data:image/png;base64,'.base64_encode(File::get(resource_path('report/logo.png'))),
        ])->render();
    }

    public static function render(Model $doc, ?string $type = null): string
    {
        return ChromePdf::render(self::html($doc, $type));
    }
}
