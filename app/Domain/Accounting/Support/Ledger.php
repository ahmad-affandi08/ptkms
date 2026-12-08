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

    /**
     * Jurnal valuta asing dihitung per angka dengan kursnya sendiri, jadi total debit dan kreditnya bisa berselisih beberapa sen dan selisih kurs
     * yang sebenarnya. Selisih itu dicatat sebagai selisih kurs terealisasi (rugi bila debit kurang, laba bila kredit kurang) supaya jurnal seimbang.
     *
     * @param  list<array<string, mixed>>  $lines
     * @return list<array<string, mixed>>
     */
    private static function withFxPlug(array $lines): array
    {
        $diff = round(array_sum(array_map(fn ($l) => (float) ($l['credit'] ?? 0) - (float) ($l['debit'] ?? 0), $lines)), 2);
        if ($diff > 0) {
            $lines[] = ['account' => self::account('fx_loss'), 'debit' => $diff, 'memo' => 'Selisih kurs'];
        } elseif ($diff < 0) {
            $lines[] = ['account' => self::account('fx_gain'), 'credit' => -$diff, 'memo' => 'Selisih kurs'];
        }

        return $lines;
    }

    public static function invoice(Invoice $invoice): ?Journal
    {
        $rate = $invoice->rateValue();
        $receivable = Fx::base($invoice->total, $rate);
        $revenue = Fx::base($invoice->total - $invoice->tax_total, $rate);

        return self::post("invoice:{$invoice->id}", $invoice->invoice_date, "Faktur penjualan {$invoice->number}", [
            ['account' => self::account('receivable'), 'debit' => $receivable, 'memo' => $invoice->customer->name],
            ['account' => self::account('revenue'), 'credit' => $revenue],
            ['account' => self::account('vat_out'), 'credit' => round($receivable - $revenue, 2)],
        ], $invoice);
    }

    public static function invoiceVoid(Invoice $invoice): ?Journal
    {
        return self::undo("invoice:{$invoice->id}", 'faktur dibatalkan');
    }

    /** Pembayaran pelanggan: uang masuk ke bank pada kurs hari bayar, piutang dihapus pada kurs faktur; selisihnya selisih kurs terealisasi. */
    public static function invoicePayment(InvoicePayment $payment): ?Journal
    {
        $money = $payment->account_id ? Account::findOrFail($payment->account_id) : self::account($payment->method === 'cash' ? 'cash' : 'bank');
        $lines = [
            ['account' => $money, 'debit' => Fx::base($payment->amount, (float) $payment->exchange_rate), 'memo' => $payment->reference],
            ['account' => self::account('receivable'), 'credit' => Fx::base($payment->amount, $payment->invoice->rateValue()), 'memo' => $payment->invoice->customer->name],
        ];
        $payment->invoice->isForeign() && $lines = self::withFxPlug($lines);

        return self::post("inv-pay:{$payment->id}", $payment->paid_on, "Pembayaran faktur {$payment->invoice->number}", $lines, $payment);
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
        $rate = $return->rateValue();
        $cost = round((float) $return->lines()->get()->sum(fn ($l) => $l->restock ? $l->qty * $l->unit_cost : 0), 2);
        $lines = [
            ['account' => self::account('revenue'), 'debit' => Fx::base($return->total - $return->tax_total, $rate)],
            ['account' => self::account('vat_out'), 'debit' => Fx::base($return->tax_total, $rate)],
            ['account' => self::account('receivable'), 'credit' => Fx::base($return->applied_total, $rate), 'memo' => $return->customer->name],
            ['account' => self::account('customer_deposit'), 'credit' => Fx::base($return->deposit_total, $rate), 'memo' => $return->customer->name],
            ['account' => self::account('inventory'), 'debit' => $cost],
            ['account' => self::account('cogs'), 'credit' => $cost],
        ];
        $return->isForeign() && $lines = self::withFxPlug($lines);

        return self::post("sales-return:{$return->id}", $return->return_date, "Retur penjualan {$return->number} atas faktur {$return->invoice->number}", $lines, $return);
    }

    public static function salesReturnVoid(SalesReturn $return): ?Journal
    {
        return self::undo("sales-return:{$return->id}", "retur {$return->number} dibatalkan");
    }

    /** Saldo kredit pelanggan dipakai membayar faktur: saldo kredit berkurang pada kurs retur, piutang pada kurs faktur; selisihnya selisih kurs terealisasi. */
    public static function salesCreditUse(SalesReturnCreditUse $use, SalesReturn $return): ?Journal
    {
        $lines = self::withFxPlug([
            ['account' => self::account('customer_deposit'), 'debit' => Fx::base($use->amount, $return->rateValue()), 'memo' => $return->customer->name],
            ['account' => self::account('receivable'), 'credit' => Fx::base($use->amount, $use->invoice->rateValue()), 'memo' => $return->customer->name],
        ]);

        return self::post("sales-credit-use:{$use->id}", $use->used_on, "Pemakaian saldo kredit {$return->number} untuk faktur {$use->invoice->number}", $lines, $use);
    }

    /** Saldo kredit dikembalikan ke pelanggan sebagai uang: saldo kredit berkurang pada kurs retur, bank pada kurs hari itu; selisihnya selisih kurs terealisasi. */
    public static function salesCreditRefund(SalesReturnCreditUse $use, SalesReturn $return, Account $account): ?Journal
    {
        $lines = self::withFxPlug([
            ['account' => self::account('customer_deposit'), 'debit' => Fx::base($use->amount, $return->rateValue()), 'memo' => $return->customer->name],
            ['account' => $account, 'credit' => Fx::base($use->amount, (float) $use->exchange_rate), 'memo' => $return->number],
        ]);

        return self::post("sales-credit-use:{$use->id}", $use->used_on, "Pengembalian saldo kredit {$return->number} ke pelanggan", $lines, $use);
    }

    /**
     * Retur pembelian: utang berkurang (sebesar yang dipakai) dan kelebihannya jadi piutang ke pemasok; PPN masukan dan nilai barang dikreditkan.
     * Barang bergudang keluar dari persediaan pada harga pokok, selisihnya dengan harga tagihan ke selisih harga pembelian; selain itu ke akun biaya barisnya.
     */
    public static function purchaseReturn(PurchaseReturn $return): ?Journal
    {
        $rate = $return->rateValue();
        $lines = [
            ['account' => self::account('payable'), 'debit' => Fx::base($return->applied_total, $rate), 'memo' => $return->supplier->name],
            ['account' => self::account('supplier_deposit'), 'debit' => Fx::base($return->receivable_total, $rate), 'memo' => $return->supplier->name],
            ['account' => self::account('vat_in'), 'credit' => Fx::base($return->tax_total, $rate)],
        ];
        foreach ($return->lines()->with('billLine')->get() as $line) {
            if ($line->restock) {
                $stock = round($line->qty * $line->unit_cost, 2);
                $variance = round(Fx::base($line->line_total, $rate) - $stock, 2);
                $lines[] = ['account' => self::account('inventory'), 'credit' => $stock, 'memo' => $line->description];
                $lines[] = ['account' => self::account('ppv'), 'credit' => max($variance, 0), 'debit' => max(-$variance, 0), 'memo' => $line->description];
            } else {
                $accountId = $line->billLine->account_id;
                $lines[] = ['account' => $accountId ? Account::findOrFail($accountId) : self::account('expense'), 'credit' => Fx::base($line->line_total, $rate), 'memo' => $line->description];
            }
        }
        $return->isForeign() && $lines = self::withFxPlug($lines);

        return self::post("purchase-return:{$return->id}", $return->return_date, "Retur pembelian {$return->number} atas tagihan {$return->bill->number}", $lines, $return);
    }

    public static function purchaseReturnVoid(PurchaseReturn $return): ?Journal
    {
        return self::undo("purchase-return:{$return->id}", "retur {$return->number} dibatalkan");
    }

    /** Piutang ke pemasok dipakai mengurangi tagihan: utang berkurang pada kurs tagihan, piutang pada kurs retur; selisihnya selisih kurs terealisasi. */
    public static function purchaseCreditUse(PurchaseReturnCreditUse $use, PurchaseReturn $return): ?Journal
    {
        $lines = self::withFxPlug([
            ['account' => self::account('payable'), 'debit' => Fx::base($use->amount, $use->bill->rateValue()), 'memo' => $return->supplier->name],
            ['account' => self::account('supplier_deposit'), 'credit' => Fx::base($use->amount, $return->rateValue()), 'memo' => $return->supplier->name],
        ]);

        return self::post("purchase-credit-use:{$use->id}", $use->used_on, "Pemakaian piutang {$return->number} untuk tagihan {$use->bill->number}", $lines, $use);
    }

    /** Pemasok mengembalikan uang: kas/bank bertambah pada kurs hari itu, piutang berkurang pada kurs retur; selisihnya selisih kurs terealisasi. */
    public static function purchaseCreditRefund(PurchaseReturnCreditUse $use, PurchaseReturn $return, Account $account): ?Journal
    {
        $lines = self::withFxPlug([
            ['account' => $account, 'debit' => Fx::base($use->amount, (float) $use->exchange_rate), 'memo' => $return->number],
            ['account' => self::account('supplier_deposit'), 'credit' => Fx::base($use->amount, $return->rateValue()), 'memo' => $return->supplier->name],
        ]);

        return self::post("purchase-credit-use:{$use->id}", $use->used_on, "Penerimaan kembali piutang {$return->number} dari pemasok", $lines, $use);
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
        $rate = $bill->rateValue();
        $poRate = $bill->order?->rateValue() ?? 1.0;
        $lines = [];
        foreach ($bill->lines()->with('orderLine')->get() as $line) {
            if ($line->orderLine) {
                // Persediaan dan "barang diterima belum ditagih" dibukukan pada kurs pesanan; harga yang berbeda ke selisih harga (kurs tagihan), dan selisih kurs ke akun kurs.
                $ordered = round($line->qty * $line->orderLine->netUnit(), 2);
                $variance = round($line->line_total - $ordered, 2);
                $price = Fx::base($variance, $rate);
                $lines[] = ['account' => self::account('grni'), 'debit' => Fx::base($ordered, $poRate), 'memo' => $line->description];
                $lines[] = ['account' => self::account('ppv'), 'debit' => max($price, 0), 'credit' => max(-$price, 0), 'memo' => $line->description];
            } else {
                $lines[] = ['account' => $line->account_id ? Account::findOrFail($line->account_id) : self::account('expense'), 'debit' => Fx::base($line->line_total, $rate), 'memo' => $line->description];
            }
        }
        $lines[] = ['account' => self::account('vat_in'), 'debit' => Fx::base($bill->tax_total, $rate)];
        $lines[] = ['account' => self::account('payable'), 'credit' => Fx::base($bill->total, $rate), 'memo' => "{$bill->supplier->name} · faktur {$bill->supplier_invoice_no}"];
        $bill->isForeign() && $lines = self::withFxPlug($lines);

        return self::post("bill:{$bill->id}", $bill->bill_date, "Tagihan pemasok {$bill->number}", $lines, $bill);
    }

    public static function billVoid(SupplierBill $bill): ?Journal
    {
        return self::undo("bill:{$bill->id}", 'tagihan dibatalkan');
    }

    /** Pembayaran pemasok: utang dihapus pada kurs tagihannya, uang keluar dari bank pada kurs pembayaran; selisihnya selisih kurs terealisasi. */
    public static function supplierPayment(SupplierPayment $payment): ?Journal
    {
        $money = $payment->account_id ? Account::findOrFail($payment->account_id) : self::account($payment->method === 'cash' ? 'cash' : 'bank');
        $payable = round((float) $payment->allocations()->with('bill')->get()->sum(fn ($a) => Fx::base($a->amount, $a->bill->rateValue())), 2);
        $lines = [
            ['account' => self::account('payable'), 'debit' => $payable, 'memo' => $payment->supplier->name],
            ['account' => $money, 'credit' => Fx::base($payment->amount, $payment->rateValue()), 'memo' => $payment->reference],
        ];
        $payment->isForeign() && $lines = self::withFxPlug($lines);

        return self::post("sup-pay:{$payment->id}", $payment->paid_on, "Pembayaran pemasok {$payment->number}", $lines, $payment);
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
