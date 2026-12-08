<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\PayslipLine;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnCreditUse;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnCreditUse;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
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

    /**
     * Retur penjualan: pendapatan dan PPN keluaran dibalik, dikreditkan ke piutang faktur (sebesar yang dipakai) dan sisanya ke saldo kredit pelanggan.
     * Barang yang kembali ke gudang menambah persediaan dan membalik harga pokok.
     */
    public static function salesReturn(SalesReturn $return): ?Journal
    {
        $cost = round((float) $return->lines()->get()->sum(fn ($l) => $l->restock ? $l->qty * $l->unit_cost : 0), 2);

        return self::post("sales-return:{$return->id}", $return->return_date, "Retur penjualan {$return->number} atas faktur {$return->invoice->number}", [
            ['account' => self::account('revenue'), 'debit' => $return->total - $return->tax_total],
            ['account' => self::account('vat_out'), 'debit' => $return->tax_total],
            ['account' => self::account('receivable'), 'credit' => $return->applied_total, 'memo' => $return->customer->name],
            ['account' => self::account('customer_deposit'), 'credit' => $return->deposit_total, 'memo' => $return->customer->name],
            ['account' => self::account('inventory'), 'debit' => $cost],
            ['account' => self::account('cogs'), 'credit' => $cost],
        ], $return);
    }

    public static function salesReturnVoid(SalesReturn $return): ?Journal
    {
        return self::undo("sales-return:{$return->id}", "retur {$return->number} dibatalkan");
    }

    /** Saldo kredit pelanggan dipakai membayar faktur: Dr saldo kredit pelanggan, Cr piutang usaha. */
    public static function salesCreditUse(SalesReturnCreditUse $use, SalesReturn $return): ?Journal
    {
        return self::post("sales-credit-use:{$use->id}", $use->used_on, "Pemakaian saldo kredit {$return->number} untuk faktur {$use->invoice->number}", [
            ['account' => self::account('customer_deposit'), 'debit' => $use->amount, 'memo' => $return->customer->name],
            ['account' => self::account('receivable'), 'credit' => $use->amount, 'memo' => $return->customer->name],
        ], $use);
    }

    /** Saldo kredit dikembalikan ke pelanggan sebagai uang: Dr saldo kredit pelanggan, Cr kas/bank. */
    public static function salesCreditRefund(SalesReturnCreditUse $use, SalesReturn $return, Account $account): ?Journal
    {
        return self::post("sales-credit-use:{$use->id}", $use->used_on, "Pengembalian saldo kredit {$return->number} ke pelanggan", [
            ['account' => self::account('customer_deposit'), 'debit' => $use->amount, 'memo' => $return->customer->name],
            ['account' => $account, 'credit' => $use->amount, 'memo' => $return->number],
        ], $use);
    }

    /**
     * Retur pembelian: utang berkurang (sebesar yang dipakai) dan kelebihannya jadi piutang ke pemasok; PPN masukan dan nilai barang dikreditkan.
     * Barang bergudang keluar dari persediaan pada harga pokok, selisihnya dengan harga tagihan ke selisih harga pembelian; selain itu ke akun biaya barisnya.
     */
    public static function purchaseReturn(PurchaseReturn $return): ?Journal
    {
        $lines = [
            ['account' => self::account('payable'), 'debit' => $return->applied_total, 'memo' => $return->supplier->name],
            ['account' => self::account('supplier_deposit'), 'debit' => $return->receivable_total, 'memo' => $return->supplier->name],
            ['account' => self::account('vat_in'), 'credit' => $return->tax_total],
        ];
        foreach ($return->lines()->with('billLine')->get() as $line) {
            if ($line->restock) {
                $stock = round($line->qty * $line->unit_cost, 2);
                $variance = round($line->line_total - $stock, 2);
                $lines[] = ['account' => self::account('inventory'), 'credit' => $stock, 'memo' => $line->description];
                $lines[] = ['account' => self::account('ppv'), 'credit' => max($variance, 0), 'debit' => max(-$variance, 0), 'memo' => $line->description];
            } else {
                $accountId = $line->billLine->account_id;
                $lines[] = ['account' => $accountId ? Account::findOrFail($accountId) : self::account('expense'), 'credit' => $line->line_total, 'memo' => $line->description];
            }
        }

        return self::post("purchase-return:{$return->id}", $return->return_date, "Retur pembelian {$return->number} atas tagihan {$return->bill->number}", $lines, $return);
    }

    public static function purchaseReturnVoid(PurchaseReturn $return): ?Journal
    {
        return self::undo("purchase-return:{$return->id}", "retur {$return->number} dibatalkan");
    }

    /** Piutang ke pemasok dipakai mengurangi tagihan: Dr utang usaha, Cr piutang ke pemasok. */
    public static function purchaseCreditUse(PurchaseReturnCreditUse $use, PurchaseReturn $return): ?Journal
    {
        return self::post("purchase-credit-use:{$use->id}", $use->used_on, "Pemakaian piutang {$return->number} untuk tagihan {$use->bill->number}", [
            ['account' => self::account('payable'), 'debit' => $use->amount, 'memo' => $return->supplier->name],
            ['account' => self::account('supplier_deposit'), 'credit' => $use->amount, 'memo' => $return->supplier->name],
        ], $use);
    }

    /** Pemasok mengembalikan uang: Dr kas/bank, Cr piutang ke pemasok. */
    public static function purchaseCreditRefund(PurchaseReturnCreditUse $use, PurchaseReturn $return, Account $account): ?Journal
    {
        return self::post("purchase-credit-use:{$use->id}", $use->used_on, "Penerimaan kembali piutang {$return->number} dari pemasok", [
            ['account' => $account, 'debit' => $use->amount, 'memo' => $return->number],
            ['account' => self::account('supplier_deposit'), 'credit' => $use->amount, 'memo' => $return->supplier->name],
        ], $use);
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
     * Persetujuan periode gaji, bertanggal akhir bulan periode. Beban = penghasilan tunai + tunjangan pajak + iuran BPJS perusahaan - potongan alfa
     * - potongan lain selain kasbon (- selisih pembulatan gaji bersih ke bawah); utang gaji = gaji bersih + BPJS pegawai + BPJS perusahaan;
     * utang PPh 21 = total PPh 21 (negatif = debit); piutang karyawan dikredit sebesar kasbon yang dipotong.
     */
    public static function payroll(PayrollRun $run): ?Journal
    {
        $slips = $run->payslips()->get();
        $sum = fn (callable $f): float => round((float) $slips->sum($f), 2);
        $cash = $sum(fn ($s) => (float) $s->gross_cash + (float) $s->tax_allowance);
        $employer = $sum(fn ($s) => $s->employerBpjs());
        $employee = $sum(fn ($s) => (float) $s->kes_employee + (float) $s->jht_employee + (float) $s->jp_employee);
        $tax = $sum(fn ($s) => (float) $s->pph21);
        $net = $sum(fn ($s) => (float) $s->net_pay);
        $otherAll = $sum(fn ($s) => (float) $s->deductions_other); // alfa + kasbon + potongan lain
        $kasbon = round((float) PayslipLine::whereIn('payslip_id', $slips->modelKeys())->where('kind', 'deduction')->where('code', 'kasbon')->sum('amount'), 2);
        $rounding = round($cash - $otherAll - $employee - $tax - $net, 2); // gaji bersih dibulatkan ke bawah di aturan penggajian: selisihnya tidak dibayarkan
        $rounding < 0 && throw new DomainException('Angka slip tidak konsisten (gaji bersih melebihi penghasilan dikurangi potongan); hitung ulang periode ini.');
        $memo = $run->title;

        return self::post("payroll:{$run->id}", self::payrollMonthEnd($run), "Penggajian {$run->title}", [
            ['account' => self::account('payroll_expense'), 'debit' => round($cash + $employer - $otherAll + $kasbon - $rounding, 2), 'memo' => $memo],
            ['account' => self::account('payroll_payable'), 'credit' => round($net + $employee + $employer, 2), 'memo' => $memo],
            ['account' => self::account('payroll_tax'), 'debit' => max(-$tax, 0), 'credit' => max($tax, 0), 'memo' => "PPh 21 {$memo}"],
            ['account' => self::account('employee_receivable'), 'credit' => $kasbon, 'memo' => "Kasbon {$memo}"],
        ], $run);
    }

    /** Pembayaran gaji bersih lewat bank pada tanggal bayar periode. */
    public static function payrollPayment(PayrollRun $run): ?Journal
    {
        $run->pay_date ?? throw new DomainException('Tanggal bayar periode gaji belum diisi.');
        $net = round((float) $run->payslips()->sum('net_pay'), 2);

        return self::post("payroll-pay:{$run->id}", $run->pay_date, "Pembayaran gaji {$run->title}", [
            ['account' => self::account('payroll_payable'), 'debit' => $net, 'memo' => $run->title],
            ['account' => self::account('bank'), 'credit' => $net, 'memo' => $run->title],
        ], $run);
    }

    /** Hari terakhir bulan periode (tanpa jam, supaya tutup buku pada tanggal itu tetap menolak). */
    private static function payrollMonthEnd(PayrollRun $run): CarbonInterface
    {
        return CarbonImmutable::create($run->year, $run->month, 1)->endOfMonth()->startOfDay();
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
            'Penggajian' => ['payroll', PayrollRun::published()->get(), self::payroll(...)],
            'Pembayaran gaji' => ['payroll-pay', PayrollRun::where('status', 'paid')->get(), self::payrollPayment(...)],
        ];
    }

    private static function dateOf(Model $doc, string $prefix): CarbonInterface
    {
        if ($doc instanceof PayrollRun) {
            return $prefix === 'payroll-pay' ? ($doc->pay_date ?? self::payrollMonthEnd($doc)) : self::payrollMonthEnd($doc);
        }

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
            $todo = $docs->filter(fn (Model $d) => ! isset($done["$prefix:{$d->getKey()}"]) && (! $start || self::dateOf($d, $prefix)->gte($start)))->values()->all();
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
