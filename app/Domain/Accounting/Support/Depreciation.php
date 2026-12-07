<?php

namespace App\Domain\Accounting\Support;

use App\Domain\Accounting\Models\FixedAsset;
use App\Domain\Accounting\Models\FixedAssetDepreciation;
use App\Domain\Accounting\Models\Journal;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Penyusutan aset tetap per bulan: rencana (pratinjau), penjurnalan satu jurnal per proses, dan pembatalan satu proses. */
final class Depreciation
{
    /**
     * Aset yang disusutkan pada bulan ini: aktif, sudah mulai disusutkan, masih punya sisa, dan belum disusutkan untuk bulan itu.
     *
     * @return Collection<int, array{asset: FixedAsset, amount: float}>
     */
    public static function plan(CarbonInterface $month): Collection
    {
        $period = $month->copy()->startOfMonth();

        $rows = [];
        $assets = FixedAsset::query()->where('status', 'active')->where('depreciation_start', '<=', $period->toDateString())
            ->whereDoesntHave('depreciations', fn ($q) => $q->whereDate('period', $period->toDateString()))->orderBy('code')->get();
        foreach ($assets as $asset) {
            $amount = $asset->nextAmount();
            $amount > 0 && $rows[] = ['asset' => $asset, 'amount' => $amount];
        }

        return collect($rows);
    }

    /** Jurnalkan penyusutan satu bulan untuk semua aset yang berhak: Dr beban penyusutan, Cr akumulasi penyusutan. */
    public static function run(CarbonInterface $month, ?User $by = null): Journal
    {
        $period = $month->copy()->startOfMonth();
        $period->gt(Biz::today()->startOfMonth()) && throw new DomainException('Penyusutan bulan depan belum bisa dijurnalkan.');

        return DB::transaction(function () use ($period, $by) {
            // Kunci semua aset aktif: dua proses bersamaan tidak menyusutkan bulan yang sama dua kali.
            FixedAsset::query()->where('status', 'active')->lockForUpdate()->get();
            $plan = self::plan($period);
            $plan->isEmpty() && throw new DomainException('Tidak ada aset yang perlu disusutkan pada bulan '.$period->format('m/Y').'.');

            $debits = [];
            $credits = [];
            foreach ($plan as ['asset' => $asset, 'amount' => $amount]) {
                $expense = $asset->expenseAccountOrDefault();
                $accumulated = $asset->accumulatedAccountOrDefault();
                $debits[$expense->id] = ['account' => $expense, 'debit' => ($debits[$expense->id]['debit'] ?? 0) + $amount];
                $credits[$accumulated->id] = ['account' => $accumulated, 'credit' => ($credits[$accumulated->id]['credit'] ?? 0) + $amount];
            }

            $end = $period->copy()->endOfMonth();
            $today = Biz::today();
            $journal = Journal::record($end->gt($today) ? $today : $end, 'Penyusutan aset tetap '.$period->format('m/Y'), [...array_values($debits), ...array_values($credits)], ['by' => $by]);

            foreach ($plan as ['asset' => $asset, 'amount' => $amount]) {
                FixedAssetDepreciation::create(['fixed_asset_id' => $asset->id, 'period' => $period->toDateString(), 'amount' => $amount, 'journal_id' => $journal->id]);
                $asset->update(['accumulated_depreciation' => round($asset->accumulated_depreciation + $amount, 2)]);
            }

            return $journal;
        });
    }

    /** Batalkan satu proses penyusutan: jurnalnya dibalik dan akumulasi tiap aset dikurangi. Tidak bisa bila ada asetnya yang sudah dilepas. */
    public static function undo(Journal $journal, ?User $by = null): Journal
    {
        return DB::transaction(function () use ($journal, $by) {
            $rows = FixedAssetDepreciation::query()->where('journal_id', $journal->id)->with('asset')->lockForUpdate()->get();
            $rows->isEmpty() && throw new DomainException('Ini bukan jurnal penyusutan aset tetap.');
            foreach ($rows as $row) {
                $row->asset->isActive() || throw new DomainException("Aset {$row->asset->code} sudah dilepas; penyusutannya tidak bisa dibatalkan.");
            }

            $reversal = $journal->reverse('pembatalan penyusutan aset tetap', null, $by);
            foreach ($rows as $row) {
                $row->asset->update(['accumulated_depreciation' => max(0.0, round($row->asset->accumulated_depreciation - $row->amount, 2))]);
                $row->delete();
            }

            return $reversal;
        });
    }
}
