<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\FxRevaluation;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnCreditUse;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPaymentAllocation;
use App\Domain\Sales\Models\Invoice;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Revaluasi akhir periode atas piutang dan utang valuta asing yang masih terbuka pada satu tanggal: nilai bukunya (kurs dokumen) disesuaikan ke kurs
 * penutupan, selisihnya ke laba/rugi kurs belum terealisasi. Jurnalnya dibalik otomatis sehari kemudian.
 */
final class FxRevaluator
{
    /**
     * Rincian per dokumen: sisa dalam mata uang dokumen pada tanggal itu, kurs dokumen, kurs penutupan, dan penyesuaian rupiahnya.
     *
     * @return array{rows: list<array<string, mixed>>, receivable: float, payable: float}
     */
    public static function preview(CarbonInterface $asOf): array
    {
        $rows = [];
        $receivable = 0.0;
        $payable = 0.0;
        $closing = [];
        $closingRate = function (string $currency) use (&$closing, $asOf): float {
            return $closing[$currency] ??= Fx::rate($currency, $asOf);
        };

        foreach (Invoice::query()->with('customer')->where('status', 'issued')->where('currency', '!=', Fx::BASE)->whereDate('invoice_date', '<=', $asOf->toDateString())->orderBy('id')->get() as $invoice) {
            $open = round($invoice->total - (float) $invoice->payments()->whereDate('paid_on', '<=', $asOf->toDateString())->sum('amount'), 2);
            if ($open <= 0.004) {
                continue;
            }
            $now = $closingRate($invoice->currency);
            $adjust = round($open * ($now - $invoice->rateValue()), 2);
            $receivable += $adjust;
            $rows[] = ['kind' => 'receivable', 'number' => $invoice->number, 'party' => $invoice->customer->name, 'currency' => $invoice->currency, 'open' => $open, 'doc_rate' => $invoice->rateValue(), 'closing_rate' => $now, 'adjustment' => $adjust];
        }

        foreach (SupplierBill::query()->with('supplier')->whereIn('status', ['open', 'hold'])->where('currency', '!=', Fx::BASE)->whereDate('bill_date', '<=', $asOf->toDateString())->orderBy('id')->get() as $bill) {
            $paid = (float) SupplierPaymentAllocation::query()->where('supplier_bill_id', $bill->id)->whereHas('payment', fn ($q) => $q->where('status', 'paid')->whereDate('paid_on', '<=', $asOf->toDateString()))->sum('amount');
            $returned = (float) PurchaseReturn::query()->where('supplier_bill_id', $bill->id)->where('status', 'posted')->whereDate('return_date', '<=', $asOf->toDateString())->sum('applied_total');
            $credited = (float) PurchaseReturnCreditUse::query()->where('supplier_bill_id', $bill->id)->where('kind', 'bill')->whereDate('used_on', '<=', $asOf->toDateString())->sum('amount');
            $open = round($bill->total - $paid - $returned - $credited, 2);
            if ($open <= 0.004) {
                continue;
            }
            $now = $closingRate($bill->currency);
            $adjust = round($open * ($now - $bill->rateValue()), 2); // + utang naik (rugi), − utang turun (laba)
            $payable += $adjust;
            $rows[] = ['kind' => 'payable', 'number' => $bill->number, 'party' => $bill->supplier->name, 'currency' => $bill->currency, 'open' => $open, 'doc_rate' => $bill->rateValue(), 'closing_rate' => $now, 'adjustment' => $adjust];
        }

        return ['rows' => $rows, 'receivable' => round($receivable, 2), 'payable' => round($payable, 2)];
    }

    /** Jurnalkan revaluasi pada tanggal itu dan jurnal baliknya sehari sesudahnya. Hanya boleh setelah revaluasi terakhir. */
    public static function run(CarbonInterface $asOf, User $by): FxRevaluation
    {
        $asOf->gt(Biz::today()) && throw new DomainException('Tanggal revaluasi tidak boleh di masa depan.');
        $last = FxRevaluation::query()->max('as_of');
        $last && $asOf->lte($last) && throw new DomainException('Revaluasi harus bertanggal setelah revaluasi terakhir ('.date('d/m/Y', (int) strtotime((string) $last)).').');

        return DB::transaction(function () use ($asOf, $by) {
            $plan = self::preview($asOf);
            $plan['rows'] || throw new DomainException('Tidak ada piutang atau utang valuta asing yang terbuka pada tanggal itu.');
            (abs($plan['receivable']) < 0.005 && abs($plan['payable']) < 0.005) && throw new DomainException('Kurs penutupan sama dengan kurs dokumen; tidak ada yang perlu disesuaikan.');

            $revaluation = FxRevaluation::create(['as_of' => $asOf->toDateString(), 'receivable_adjustment' => $plan['receivable'], 'payable_adjustment' => $plan['payable'], 'created_by' => $by->id]);
            $lines = self::lines($plan['receivable'], $plan['payable']);
            $journal = Journal::record($asOf, 'Revaluasi kurs piutang dan utang valuta asing '.$asOf->format('d/m/Y'), $lines, ['source' => $revaluation, 'source_key' => "fx-reval:{$revaluation->id}", 'by' => $by]);
            $reversal = Journal::record($asOf->copy()->addDay(), 'Pembalik otomatis revaluasi kurs '.$asOf->format('d/m/Y'), self::lines(-$plan['receivable'], -$plan['payable']), ['source' => $revaluation, 'source_key' => "fx-reval:{$revaluation->id}:rev", 'by' => $by]);
            $revaluation->update(['journal_id' => $journal->id, 'reversal_journal_id' => $reversal->id]);

            return $revaluation;
        });
    }

    /** Batalkan revaluasi terakhir: kedua jurnalnya dibalik (bertanggal hari ini) sehingga revaluasi untuk tanggal itu bisa dibuat ulang. */
    public static function undo(FxRevaluation $revaluation, User $by): void
    {
        DB::transaction(function () use ($revaluation, $by) {
            $latest = FxRevaluation::query()->max('as_of');
            $latest && $revaluation->as_of->lt($latest) && throw new DomainException('Hanya revaluasi terakhir yang bisa dibatalkan.');
            // Jurnal balik yang bertanggal esok dibalik pada tanggalnya sendiri supaya saldo hari ini tidak menyimpang sehari.
            foreach ([$revaluation->journal_id, $revaluation->reversal_journal_id] as $id) {
                $journal = $id ? Journal::query()->findOrFail($id) : null;
                $journal?->reverse('revaluasi kurs dibatalkan', null, $by, $journal->date->gt(Biz::today()) ? $journal->date : null);
            }
            $revaluation->delete();
        });
    }

    /**
     * Piutang naik (+) menaikkan piutang dan mencatat laba belum terealisasi; utang naik (+) menaikkan utang dan mencatat rugi. Angka negatif sebaliknya.
     *
     * @return list<array<string, mixed>>
     */
    private static function lines(float $receivable, float $payable): array
    {
        $lines = [];
        $net = round($receivable - $payable, 2); // + laba, − rugi
        $receivable != 0.0 && $lines[] = ['account' => AccountingSettings::account('receivable'), 'debit' => max($receivable, 0), 'credit' => max(-$receivable, 0), 'memo' => 'Revaluasi piutang valuta asing'];
        $payable != 0.0 && $lines[] = ['account' => AccountingSettings::account('payable'), 'debit' => max(-$payable, 0), 'credit' => max($payable, 0), 'memo' => 'Revaluasi utang valuta asing'];
        $net > 0 && $lines[] = ['account' => AccountingSettings::account('fx_unrealized_gain'), 'credit' => $net, 'memo' => 'Laba kurs belum terealisasi'];
        $net < 0 && $lines[] = ['account' => AccountingSettings::account('fx_unrealized_loss'), 'debit' => -$net, 'memo' => 'Rugi kurs belum terealisasi'];

        return $lines;
    }

    /**
     * Penyesuaian revaluasi yang masih berlaku hari ini (jurnal baliknya bertanggal besok): dipakai Pemeriksaan Buku supaya buku besar dan buku pembantu sebanding.
     *
     * @return array{receivable: float, payable: float}
     */
    public static function active(): array
    {
        $rows = FxRevaluation::query()->stillActive(Biz::today())->get();

        return ['receivable' => round((float) $rows->sum('receivable_adjustment'), 2), 'payable' => round((float) $rows->sum('payable_adjustment'), 2)];
    }
}
