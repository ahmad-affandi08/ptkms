<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Sales\Models\Invoice;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Rekap PPN satu masa pajak (bulan) untuk bahan SPT Masa PPN: faktur penjualan terbit (keluaran) dan tagihan pemasok yang sudah dibukukan (masukan),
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

        $output = array_values(Invoice::query()->with('customer')->where('status', 'issued')->where('tax_total', '>', 0)
            ->whereBetween('invoice_date', [$from->toDateString(), $to->toDateString()])->orderBy('invoice_date')->orderBy('number')->get()
            ->map(fn (Invoice $i) => [
                'date' => $i->invoice_date->toDateString(), 'number' => $i->number, 'tax_invoice_no' => $i->tax_invoice_no, 'party' => $i->customer->name, 'npwp' => $i->customer->npwp,
                'base' => round($i->total - $i->tax_total, 2), 'vat' => $i->tax_total, 'url' => route('admin.sales.invoices.show', $i),
            ])->all());

        // Tagihan baru masuk buku setelah dibukukan (ditahan atau terbuka); draf dan yang dibatalkan tidak dihitung.
        $input = array_values(SupplierBill::query()->with('supplier')->whereIn('status', ['hold', 'open'])->where('tax_total', '>', 0)
            ->whereBetween('bill_date', [$from->toDateString(), $to->toDateString()])->orderBy('bill_date')->orderBy('number')->get()
            ->map(fn (SupplierBill $b) => [
                'date' => $b->bill_date->toDateString(), 'number' => $b->number, 'tax_invoice_no' => $b->tax_invoice_no, 'party' => $b->supplier->name, 'npwp' => $b->supplier->npwp,
                'base' => round($b->total - $b->tax_total, 2), 'vat' => $b->tax_total, 'url' => route('admin.purchasing.supplier-bills.show', $b),
            ])->all());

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
            'missing_tax_invoice' => count(array_filter([...$output, ...$input], fn (array $r) => blank($r['tax_invoice_no']))),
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
