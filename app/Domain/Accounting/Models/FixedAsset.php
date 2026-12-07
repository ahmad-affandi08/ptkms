<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Support\AccountingSettings;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Aset tetap dengan penyusutan garis lurus bulanan: (harga perolehan − nilai sisa) / umur ekonomis, mulai bulan `depreciation_start`.
 * Penyusutan yang sudah dijurnalkan ada di `fixed_asset_depreciations`; `accumulated_depreciation` adalah jumlah awal + terjurnal.
 *
 * @property string $code
 * @property string $name
 * @property string $category
 * @property string $status
 * @property CarbonInterface $acquired_on
 * @property CarbonInterface $depreciation_start
 * @property CarbonInterface|null $disposed_on
 * @property float $cost
 * @property float $residual_value
 * @property int $useful_life_months
 * @property float $accumulated_opening
 * @property float $accumulated_depreciation
 * @property float|null $disposal_proceeds
 */
class FixedAsset extends Model
{
    use Audited, LocksRow;

    public const CATEGORIES = ['vehicle' => 'Kendaraan', 'equipment' => 'Peralatan dan mesin', 'computer' => 'Komputer dan elektronik', 'furniture' => 'Perabot kantor', 'building' => 'Bangunan', 'other' => 'Lainnya'];

    /** Saran umur ekonomis (bulan) per kategori; sesuaikan dengan kebijakan perusahaan dan konsultan pajak. */
    public const SUGGESTED_LIFE = ['vehicle' => 96, 'equipment' => 96, 'computer' => 48, 'furniture' => 48, 'building' => 240, 'other' => 48];

    public const STATUSES = ['active' => 'Aktif', 'disposed' => 'Dilepas'];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'acquired_on' => 'date', 'depreciation_start' => 'date', 'disposed_on' => 'date', 'cost' => 'float', 'residual_value' => 'float', 'accumulated_opening' => 'float',
            'accumulated_depreciation' => 'float', 'disposal_proceeds' => 'float',
        ];
    }

    /** @return HasMany<FixedAssetDepreciation, $this> */
    public function depreciations(): HasMany
    {
        return $this->hasMany(FixedAssetDepreciation::class)->orderBy('period');
    }

    /** @return BelongsTo<Account, $this> */
    public function assetAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'asset_account_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function accumulatedAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'accumulated_account_id');
    }

    /** @return BelongsTo<Account, $this> */
    public function expenseAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'expense_account_id');
    }

    /** Total yang boleh disusutkan. */
    public function depreciable(): float
    {
        return round($this->cost - $this->residual_value, 2);
    }

    /** Penyusutan per bulan (garis lurus). */
    public function monthly(): float
    {
        return round($this->depreciable() / max(1, $this->useful_life_months), 2);
    }

    /**
     * Penyusutan bulan berikutnya: sebesar `monthly()`, kecuali sisanya tinggal selisih pembulatan atau kurang dari sebulan; bulan terakhir
     * menghabiskan sisa supaya tidak ada bulan tambahan bernilai sen.
     */
    public function nextAmount(): float
    {
        $remaining = $this->remaining();
        $monthly = $this->monthly();

        return $remaining - $monthly <= round(0.01 * $this->useful_life_months, 2) ? $remaining : $monthly;
    }

    /** Sisa yang belum disusutkan. */
    public function remaining(): float
    {
        return max(0.0, round($this->depreciable() - $this->accumulated_depreciation, 2));
    }

    /** Nilai buku = harga perolehan − akumulasi penyusutan. */
    public function bookValue(): float
    {
        return round($this->cost - $this->accumulated_depreciation, 2);
    }

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    /** Sudah ada penyusutan terjurnal: angka dasarnya (harga, umur, akun) tidak boleh diubah lagi. */
    public function hasDepreciation(): bool
    {
        return $this->depreciations()->exists();
    }

    public function assetAccountOrDefault(): Account
    {
        return $this->assetAccount ?? AccountingSettings::account('fixed_asset');
    }

    public function accumulatedAccountOrDefault(): Account
    {
        return $this->accumulatedAccount ?? AccountingSettings::account('accum_depreciation');
    }

    public function expenseAccountOrDefault(): Account
    {
        return $this->expenseAccount ?? AccountingSettings::account('depreciation_expense');
    }

    /**
     * Lepas atau jual aset: Dr kas/bank (hasil), Dr akumulasi penyusutan, Cr aset (harga perolehan), selisihnya ke laba atau rugi pelepasan aset.
     * Penyusutan bulan berjalan tidak ikut dihitung; jurnalkan dulu bila perlu.
     */
    public function dispose(CarbonInterface $date, float $proceeds, ?Account $receiving, ?User $by = null): Journal
    {
        return DB::transaction(function () use ($date, $proceeds, $receiving, $by) {
            $this->lockFresh();
            $this->isActive() || throw new DomainException('Aset ini sudah dilepas.');
            $date->lt($this->acquired_on) && throw new DomainException('Tanggal pelepasan tidak boleh sebelum tanggal perolehan.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal pelepasan tidak boleh di masa depan.');
            $proceeds = round($proceeds, 2);
            $proceeds < 0 && throw new DomainException('Hasil pelepasan tidak boleh negatif.');
            $proceeds > 0 && $receiving === null && throw new DomainException('Pilih akun kas atau bank penerima hasil pelepasan.');

            $gain = round($proceeds - $this->bookValue(), 2);
            $lines = [
                ['account' => $receiving, 'debit' => $proceeds, 'memo' => 'Hasil pelepasan'],
                ['account' => $this->accumulatedAccountOrDefault(), 'debit' => $this->accumulated_depreciation],
                ['account' => $this->assetAccountOrDefault(), 'credit' => $this->cost],
                ...$gain > 0 ? [['account' => AccountingSettings::account('asset_gain'), 'credit' => $gain, 'memo' => 'Laba pelepasan aset']] : [],
                ...$gain < 0 ? [['account' => AccountingSettings::account('asset_loss'), 'debit' => -$gain, 'memo' => 'Rugi pelepasan aset']] : [],
            ];
            $journal = Journal::record($date, "Pelepasan aset {$this->code} {$this->name}", $lines, ['by' => $by]);
            $this->update(['status' => 'disposed', 'disposed_on' => $date->toDateString(), 'disposal_proceeds' => $proceeds, 'disposal_journal_id' => $journal->id]);

            return $journal;
        });
    }

    /**
     * Jurnal perolehan: Dr akun aset, Cr akun pembayaran (kas/bank atau utang). Dilewati bila tanggal perolehan sebelum tanggal mulai pencatatan
     * (saldonya sudah masuk lewat saldo awal) atau tidak ada akun pembayaran.
     */
    public function recordAcquisition(?Account $payment, ?User $by = null): ?Journal
    {
        $start = AccountingSettings::startDate();
        if ($payment === null || ($start && $this->acquired_on->lt($start)) || $this->acquisition_journal_id) {
            return null;
        }

        $journal = Journal::record($this->acquired_on, "Perolehan aset {$this->code} {$this->name}", [
            ['account' => $this->assetAccountOrDefault(), 'debit' => $this->cost],
            ['account' => $payment, 'credit' => $this->cost],
        ], ['source' => $this, 'source_key' => "fixed-asset:{$this->id}", 'by' => $by]);
        $this->update(['acquisition_journal_id' => $journal->id]);

        return $journal;
    }

    public static function nextCode(): string
    {
        return 'AST-'.str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
    }
}
