<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Support\AccountingSettings;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Biz;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * Jurnal: hanya ditambah, tidak diubah atau dihapus. Salah catat dikoreksi dengan jurnal pembalik.
 *
 * @property CarbonInterface $date
 * @property string $number
 * @property string $description
 * @property string $kind
 * @property int|null $reversal_of_id
 * @property bool|null $reversals_exists terisi bila dimuat dengan withExists('reversals')
 * @property float|string|null $total_debit terisi bila dimuat dengan withSum('lines as total_debit', 'debit')
 */
class Journal extends Model
{
    use Audited, LocksRow;

    /** Jenis dokumen sumber (alias morph di journals.source_type) => nama yang dibaca orang. */
    public const SOURCES = [
        'invoice' => 'Faktur penjualan', 'invoice_payment' => 'Pembayaran pelanggan', 'delivery_order' => 'Surat jalan', 'stock_receipt' => 'Penerimaan barang',
        'stock_adjustment' => 'Penyesuaian stok', 'supplier_bill' => 'Tagihan pemasok', 'supplier_payment' => 'Pembayaran pemasok', 'finance_voucher' => 'Voucher pembayaran',
        'payroll_run' => 'Penggajian', 'fixed_asset' => 'Aset tetap', 'sales_return' => 'Retur penjualan', 'purchase_return' => 'Retur pembelian',
        'fx_revaluation' => 'Revaluasi kurs', 'sales_return_credit_use' => 'Saldo kredit pelanggan', 'purchase_return_credit_use' => 'Piutang ke pemasok',
    ];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['date' => 'date'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Jurnal tidak boleh diubah; buat jurnal pembalik.'));
        static::deleting(fn () => throw new LogicException('Jurnal tidak boleh dihapus; buat jurnal pembalik.'));
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return MorphTo<Model, $this> */
    public function source(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<Journal, $this> */
    public function reversals(): HasMany
    {
        return $this->hasMany(self::class, 'reversal_of_id');
    }

    /** @return BelongsTo<Journal, $this> */
    public function reversalOf(): BelongsTo
    {
        return $this->belongsTo(self::class, 'reversal_of_id');
    }

    public function isReversed(): bool
    {
        return static::where('reversal_of_id', $this->id)->exists();
    }

    /** Jurnal penyusutan atau pelepasan aset tetap: dibalik lewat halaman Aset Tetap supaya akumulasi asetnya ikut benar. */
    public function isFixedAssetEntry(): bool
    {
        return FixedAssetDepreciation::where('journal_id', $this->id)->exists() || FixedAsset::where('disposal_journal_id', $this->id)->orWhere('acquisition_journal_id', $this->id)->exists();
    }

    public function total(): float
    {
        return round((float) $this->lines()->sum('debit'), 2);
    }

    /**
     * Mencatat jurnal yang seimbang. Tiap baris: ['account' => Account|int, 'debit' => x, 'credit' => y, 'memo' => ...].
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @param  array{kind?: string, source?: Model, source_key?: string, reversal_of?: int, by?: User|null}  $options
     */
    public static function record(CarbonInterface $date, string $description, array $lines, array $options = []): self
    {
        $locked = AccountingSettings::lockedUntil();
        $locked && $date->lte($locked) && throw new DomainException('Periode sampai '.$locked->format('d/m/Y').' sudah ditutup; tanggal jurnal harus setelahnya.');

        $rows = [];
        foreach ($lines as $line) {
            $debit = round((float) ($line['debit'] ?? 0), 2);
            $credit = round((float) ($line['credit'] ?? 0), 2);
            ($debit >= 0 && $credit >= 0 && ! ($debit > 0 && $credit > 0)) || throw new DomainException('Tiap baris jurnal diisi di debit atau kredit saja, tidak negatif.');
            if ($debit == 0.0 && $credit == 0.0) {
                continue;
            }
            $account = $line['account'] instanceof Account ? $line['account'] : Account::findOrFail((int) $line['account']);
            ($account->is_active) || throw new DomainException("Akun {$account->label()} tidak aktif.");
            $rows[] = ['account_id' => $account->id, 'debit' => $debit, 'credit' => $credit, 'memo' => $line['memo'] ?? null];
        }
        count($rows) >= 2 || throw new DomainException('Jurnal minimal memuat dua baris bernilai.');
        abs(array_sum(array_column($rows, 'debit')) - array_sum(array_column($rows, 'credit'))) < 0.005 || throw new DomainException('Jurnal tidak seimbang: total debit harus sama dengan total kredit.');

        return DB::transaction(function () use ($date, $description, $rows, $options) {
            $source = $options['source'] ?? null;
            $journal = static::create([
                'number' => DocumentNumber::next('JV', $date), 'date' => $date, 'description' => $description, 'kind' => $options['kind'] ?? 'auto',
                'source_key' => $options['source_key'] ?? null, 'source_type' => $source?->getMorphClass(), 'source_id' => $source?->getKey(),
                'reversal_of_id' => $options['reversal_of'] ?? null, 'created_by' => ($options['by'] ?? auth()->user())?->id,
            ]);
            $journal->lines()->createMany($rows);

            return $journal;
        });
    }

    /** Jurnal pembalik: baris yang sama dengan debit dan kredit ditukar, bertanggal hari ini (atau `$on`, mis. untuk jurnal yang bertanggal esok). */
    public function reverse(string $reason, ?string $sourceKey = null, ?User $by = null, ?CarbonInterface $on = null): self
    {
        return DB::transaction(function () use ($reason, $sourceKey, $by, $on) {
            // Jurnal dikunci: dua klik "Balik" tidak menghasilkan dua jurnal pembalik (saldo akun berbalik dua kali).
            $this->lockFresh();
            $this->reversal_of_id && throw new DomainException('Jurnal pembalik tidak dibalik lagi; buat jurnal baru.');
            $this->isReversed() && throw new DomainException('Jurnal ini sudah dibalik.');

            $lines = $this->lines->map(fn (JournalLine $l) => ['account' => $l->account_id, 'debit' => $l->credit, 'credit' => $l->debit, 'memo' => $l->memo])->all();

            return static::record($on ?? Biz::today(), "Pembalik {$this->number}: $reason", $lines, [
                'kind' => $this->kind, 'source_key' => $sourceKey, 'reversal_of' => $this->id, 'by' => $by,
            ] + ($this->source_type ? ['source' => $this->source] : []));
        });
    }
}
