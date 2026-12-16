<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesReturn;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Rekap PPN satu masa pajak (bulan) untuk bahan SPT Masa PPN: faktur penjualan terbit (keluaran) dan tagihan pemasok yang sudah dibukukan (masukan),
 * dikurangi retur (nota retur) pada masa returnya, dalam rupiah,
 * dibandingkan dengan mutasi akun PPN di buku besar. Ini rekap pendukung, bukan pengganti e-Faktur/Coretax.
 */
final class Vat
{
    /**
     * @return array{
     *     output: list<array<string, mixed>>, input: list<array<string, mixed>>,
     *     totals: array{output_base: float, output_vat: float, input_base: float, input_vat: float, payable: float},
     *     ledger: array{output: float, input: float, output_diff: float, input_diff: float},
     *     missing_tax_invoice: int
     * }
     */
    public static function month(CarbonInterface $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();

        $range = [$from->toDateString(), $to->toDateString()];
        // Nilai dalam rupiah dengan kurs dokumen, dibulatkan persis seperti jurnalnya (Ledger), supaya rekap dan buku besar bisa dicocokkan.
        $row = fn (Model $doc, string $date, ?string $faktur, Model $party, float $base, float $vat, string $url, bool $return = false) => [
            'date' => $date, 'number' => $doc->getAttribute('number'), 'tax_invoice_no' => $faktur, 'party' => $party->getAttribute('name'), 'npwp' => $party->getAttribute('npwp'),
            'base' => $base, 'vat' => $vat, 'url' => $url, 'return' => $return,
        ];

        $output = [
            ...Invoice::query()->with('customer')->where('status', 'issued')->where('tax_total', '>', 0)->whereBetween('invoice_date', $range)->get()
                ->map(fn (Invoice $i) => $row($i, $i->invoice_date->toDateString(), $i->tax_invoice_no, $i->customer,
                    $base = Fx::base($i->total - $i->tax_total, $i->rateValue()), round(Fx::base($i->total, $i->rateValue()) - $base, 2), route('admin.sales.invoices.show', $i))),
            // Retur penjualan (nota retur) mengurangi PPN keluaran pada masa returnya, sama seperti jurnalnya.
            ...SalesReturn::query()->with(['customer', 'invoice'])->where('status', 'posted')->where('tax_total', '>', 0)->whereBetween('return_date', $range)->get()
                ->map(fn (SalesReturn $r) => $row($r, $r->return_date->toDateString(), $r->invoice->tax_invoice_no, $r->customer,
                    -Fx::base($r->total - $r->tax_total, $r->rateValue()), -Fx::base($r->tax_total, $r->rateValue()), route('admin.sales.sales-returns.show', $r), true)),
        ];

        // Tagihan baru masuk buku setelah dibukukan (ditahan atau terbuka); draf dan yang dibatalkan tidak dihitung.
        $input = [
            ...SupplierBill::query()->with('supplier')->whereIn('status', ['hold', 'open'])->where('tax_total', '>', 0)->whereBetween('bill_date', $range)->get()
                ->map(fn (SupplierBill $b) => $row($b, $b->bill_date->toDateString(), $b->tax_invoice_no, $b->supplier,
                    Fx::base($b->total - $b->tax_total, $b->rateValue()), Fx::base($b->tax_total, $b->rateValue()), route('admin.purchasing.supplier-bills.show', $b))),
            ...PurchaseReturn::query()->with(['supplier', 'bill'])->where('status', 'posted')->where('tax_total', '>', 0)->whereBetween('return_date', $range)->get()
                ->map(fn (PurchaseReturn $r) => $row($r, $r->return_date->toDateString(), $r->bill->tax_invoice_no, $r->supplier,
                    -Fx::base($r->total - $r->tax_total, $r->rateValue()), -Fx::base($r->tax_total, $r->rateValue()), route('admin.purchasing.purchase-returns.show', $r), true)),
        ];
        $sort = fn (array $a, array $b) => [$a['date'], $a['number']] <=> [$b['date'], $b['number']];
        usort($output, $sort);
        usort($input, $sort);

        $outputVat = round(array_sum(array_column($output, 'vat')), 2);
        $inputVat = round(array_sum(array_column($input, 'vat')), 2);

        $outLedger = self::ledger('vat_out', $from, $to, credit: true);
        $inLedger = self::ledger('vat_in', $from, $to, credit: false);

        return [
            'output' => $output, 'input' => $input,
            'totals' => [
                'output_base' => round(array_sum(array_column($output, 'base')), 2), 'output_vat' => $outputVat,
                'input_base' => round(array_sum(array_column($input, 'base')), 2), 'input_vat' => $inputVat,
                'payable' => round($outputVat - $inputVat, 2),
            ],
            'ledger' => ['output' => $outLedger, 'input' => $inLedger, 'output_diff' => round($outLedger - $outputVat, 2), 'input_diff' => round($inLedger - $inputVat, 2)],
            'missing_tax_invoice' => count(array_filter([...$output, ...$input], fn (array $r) => ! $r['return'] && blank($r['tax_invoice_no']))),
        ];
    }

    /** Mutasi akun PPN di buku besar pada rentang tanggal: kredit − debit untuk keluaran, debit − kredit untuk masukan. */
    private static function ledger(string $key, CarbonInterface $from, CarbonInterface $to, bool $credit): float
    {
        $sums = DB::table('journal_lines')->join('journals', 'journals.id', '=', 'journal_lines.journal_id')
            ->where('journal_lines.account_id', AccountingSettings::account($key)->id)
            ->whereBetween('journals.date', [$from->toDateString(), $to->toDateString()])
            ->selectRaw('COALESCE(SUM(journal_lines.debit), 0) as d, COALESCE(SUM(journal_lines.credit), 0) as c')->first();

        return round($credit ? (float) $sums->c - (float) $sums->d : (float) $sums->d - (float) $sums->c, 2);
    }
}
