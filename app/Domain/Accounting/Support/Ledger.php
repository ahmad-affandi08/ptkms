<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Enumerable;

/**
 * Jurnal otomatis dari dokumen. Setiap dokumen dijurnalkan sekali (source_key), di transaksi yang sama dengan dokumennya,
 * sehingga dokumen dan jurnalnya tidak pernah berbeda. Dokumen sebelum tanggal mulai pencatatan dilewati.
 */
final class Ledger
{
    private static function account(string $key): Account
    {
        return AccountingSettings::account($key);
    }

    /** @param list<array<string, mixed>> $lines */
    private static function post(string $key, CarbonInterface $date, string $description, array $lines, Model $source): ?Journal
    {
        $start = AccountingSettings::startDate();
        if (($start && $date->lt($start)) || Journal::where('source_key', $key)->exists()) {
            return null;
        }
        $lines = array_values(array_filter($lines, fn ($l) => round((float) ($l['debit'] ?? 0), 2) != 0.0 || round((float) ($l['credit'] ?? 0), 2) != 0.0));

        return $lines ? Journal::record($date, $description, $lines, ['source_key' => $key, 'source' => $source]) : null;
    }

    private static function undo(string $key, string $reason): ?Journal
    {
        $original = Journal::where('source_key', $key)->first();

        return $original && ! $original->isReversed() ? $original->reverse($reason, $key.':void') : null;
    }

    public static function invoice(Invoice $invoice): ?Journal
    {
        return self::post("invoice:{$invoice->id}", $invoice->invoice_date, "Faktur penjualan {$invoice->number}", [
            ['account' => self::account('receivable'), 'debit' => $invoice->total, 'memo' => $invoice->customer->name],
            ['account' => self::account('revenue'), 'credit' => $invoice->total - $invoice->tax_total],
            ['account' => self::account('vat_out'), 'credit' => $invoice->tax_total],
        ], $invoice);
    }

    public static function invoiceVoid(Invoice $invoice): ?Journal
    {
        return self::undo("invoice:{$invoice->id}", 'faktur dibatalkan');
    }

    public static function invoicePayment(InvoicePayment $payment): ?Journal
    {
        $money = $payment->account_id ? Account::findOrFail($payment->account_id) : self::account($payment->method === 'cash' ? 'cash' : 'bank');

        return self::post("inv-pay:{$payment->id}", $payment->paid_on, "Pembayaran faktur {$payment->invoice->number}", [
            ['account' => $money, 'debit' => $payment->amount, 'memo' => $payment->reference],
            ['account' => self::account('receivable'), 'credit' => $payment->amount, 'memo' => $payment->invoice->customer->name],
        ], $payment);
    }

    /** Harga pokok barang yang dikirim: jumlah keluar dikali harga pokok rata-rata saat pengiriman. */
    public static function delivery(DeliveryOrder $delivery): ?Journal
    {
        $cost = round((float) StockMovement::where('source_type', $delivery->getMorphClass())->where('source_id', $delivery->id)->get()->sum(fn (StockMovement $m) => -$m->qty * (float) $m->unit_cost), 2);

        return self::post("delivery:{$delivery->id}", $delivery->delivery_date, "Harga pokok surat jalan {$delivery->number}", [
            ['account' => self::account('cogs'), 'debit' => $cost],
            ['account' => self::account('inventory'), 'credit' => $cost],
        ], $delivery);
    }

    public static function receipt(StockReceipt $receipt): ?Journal
    {
        $value = round((float) $receipt->lines()->get()->sum(fn ($l) => (float) $l->qty * (float) $l->unit_cost), 2);

        return self::post("receipt:{$receipt->id}", $receipt->received_on, "Penerimaan barang {$receipt->number}", [
            ['account' => self::account('inventory'), 'debit' => $value],
            ['account' => self::account('grni'), 'credit' => $value, 'memo' => $receipt->supplier_name],
        ], $receipt);
    }

    public static function adjustment(StockAdjustment $adjustment): ?Journal
    {
        $value = round((float) StockMovement::with('item')->where('source_type', $adjustment->getMorphClass())->where('source_id', $adjustment->id)->get()
            ->sum(fn (StockMovement $m) => $m->qty * (float) $m->item->avg_cost), 2);

        return self::post("adjustment:{$adjustment->id}", $adjustment->adjusted_on, "Penyesuaian stok {$adjustment->number}: {$adjustment->reason}", [
            ['account' => self::account('inventory'), 'debit' => max($value, 0), 'credit' => max(-$value, 0)],
            ['account' => self::account('stock_diff'), 'debit' => max(-$value, 0), 'credit' => max($value, 0)],
        ], $adjustment);
    }

    /**
     * Tagihan pemasok. Baris dari pesanan pembelian melunasi "barang diterima belum ditagih" sebesar nilai pesanannya, dan selisih harga
     * ke akun selisih; baris langsung (jasa, biaya) masuk ke akun biayanya.
     */
    public static function bill(SupplierBill $bill): ?Journal
    {
        $lines = [];
        foreach ($bill->lines()->with('orderLine')->get() as $line) {
            if ($line->orderLine) {
                $ordered = round($line->qty * $line->orderLine->netUnit(), 2);
                $variance = round($line->line_total - $ordered, 2);
                $lines[] = ['account' => self::account('grni'), 'debit' => $ordered, 'memo' => $line->description];
                $lines[] = ['account' => self::account('ppv'), 'debit' => max($variance, 0), 'credit' => max(-$variance, 0), 'memo' => $line->description];
            } else {
                $lines[] = ['account' => $line->account_id ? Account::findOrFail($line->account_id) : self::account('expense'), 'debit' => $line->line_total, 'memo' => $line->description];
            }
        }
        $lines[] = ['account' => self::account('vat_in'), 'debit' => $bill->tax_total];
        $lines[] = ['account' => self::account('payable'), 'credit' => $bill->total, 'memo' => "{$bill->supplier->name} · faktur {$bill->supplier_invoice_no}"];

        return self::post("bill:{$bill->id}", $bill->bill_date, "Tagihan pemasok {$bill->number}", $lines, $bill);
    }

    public static function billVoid(SupplierBill $bill): ?Journal
    {
        return self::undo("bill:{$bill->id}", 'tagihan dibatalkan');
    }

    public static function supplierPayment(SupplierPayment $payment): ?Journal
    {
        $money = $payment->account_id ? Account::findOrFail($payment->account_id) : self::account($payment->method === 'cash' ? 'cash' : 'bank');

        return self::post("sup-pay:{$payment->id}", $payment->paid_on, "Pembayaran pemasok {$payment->number}", [
            ['account' => self::account('payable'), 'debit' => $payment->amount, 'memo' => $payment->supplier->name],
            ['account' => $money, 'credit' => $payment->amount, 'memo' => $payment->reference],
        ], $payment);
    }

    /** Voucher pembayaran bank yang sudah ditandatangani: tiap item ke akun sesuai nomor akunnya (bila ada di bagan akun), selisihnya dari bank. */
    public static function voucher(FinanceVoucher $voucher): ?Journal
    {
        Chart::ensure();
        $accounts = Account::whereIn('code', $voucher->items()->pluck('acc_no')->all())->get()->keyBy('code');
        $lines = [];
        foreach ($voucher->items as $item) {
            $lines[] = ['account' => $accounts[$item->acc_no] ?? self::account('expense'), 'debit' => (float) $item->amount, 'memo' => trim("{$item->acc_no} {$item->account_name} {$item->description}")];
        }
        $lines[] = ['account' => self::account('bank'), 'credit' => (float) $voucher->total_amount, 'memo' => $voucher->voucher_no];

        return self::post("voucher:{$voucher->id}", $voucher->voucher_date, "Voucher pembayaran {$voucher->voucher_no}", $lines, $voucher);
    }

    /**
     * Dokumen aktif per jenis: [label => [awalan kunci, dokumen, pembuat jurnal]].
     *
     * @return array<string, array{0: string, 1: Enumerable<int, covariant Model>, 2: \Closure}>
     */
    private static function sources(): array
    {
        return [
            'Faktur penjualan' => ['invoice', Invoice::where('status', 'issued')->with('customer')->get(), self::invoice(...)],
            'Pembayaran pelanggan' => ['inv-pay', InvoicePayment::with('invoice.customer')->whereHas('invoice', fn ($q) => $q->where('status', 'issued'))->get(), self::invoicePayment(...)],
            'Surat jalan' => ['delivery', DeliveryOrder::where('status', 'shipped')->get(), self::delivery(...)],
            'Penerimaan barang' => ['receipt', StockReceipt::where('status', 'posted')->get(), self::receipt(...)],
            'Penyesuaian stok' => ['adjustment', StockAdjustment::where('status', 'posted')->get(), self::adjustment(...)],
            'Tagihan pemasok' => ['bill', SupplierBill::whereIn('status', ['open', 'hold'])->with('supplier')->get(), self::bill(...)],
            'Pembayaran pemasok' => ['sup-pay', SupplierPayment::where('status', 'paid')->with('supplier')->get(), self::supplierPayment(...)],
            'Voucher pembayaran' => ['voucher', FinanceVoucher::where('status', 'signed')->get(), self::voucher(...)],
        ];
    }

    private static function dateOf(Model $doc): CarbonInterface
    {
        /** @var CarbonInterface */
        return $doc->getAttribute(match (true) {
            $doc instanceof Invoice => 'invoice_date', $doc instanceof InvoicePayment, $doc instanceof SupplierPayment => 'paid_on', $doc instanceof DeliveryOrder => 'delivery_date',
            $doc instanceof StockReceipt => 'received_on', $doc instanceof StockAdjustment => 'adjusted_on', $doc instanceof SupplierBill => 'bill_date', default => 'voucher_date',
        });
    }

    /**
     * Dokumen aktif yang belum berjurnal dan bertanggal pada atau setelah tanggal mulai, per jenis.
     *
     * @return array<string, array<int, Model>>
     */
    public static function pending(): array
    {
        $start = AccountingSettings::startDate();
        $done = array_flip(Journal::whereNotNull('source_key')->pluck('source_key')->all());
        $pending = [];
        foreach (self::sources() as $label => [$prefix, $docs]) {
            $todo = $docs->filter(fn (Model $d) => ! isset($done["$prefix:{$d->getKey()}"]) && (! $start || self::dateOf($d)->gte($start)))->values()->all();
            $todo && $pending[$label] = $todo;
        }

        return $pending;
    }

    /**
     * Menjurnalkan dokumen yang belum berjurnal (dokumen lama, atau dibuat sebelum akuntansi dipakai). Aman diulang.
     *
     * @return array<string, int> label => jumlah dokumen yang dijurnalkan
     */
    public static function backfill(): array
    {
        $makers = array_map(fn ($source) => $source[2], self::sources());
        $done = [];
        foreach (self::pending() as $label => $docs) {
            foreach ($docs as $doc) {
                $makers[$label]($doc) && $done[$label] = ($done[$label] ?? 0) + 1;
            }
        }

        return $done;
    }
}
