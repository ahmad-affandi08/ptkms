<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Support\Stock;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCurrency;
use App\Models\Concerns\PricedDocument;
use App\Models\User;
use App\Support\Biz;
use App\Support\DocumentNumber;
use App\Support\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Retur pembelian (nota debit) atas satu tagihan pemasok. Nilainya mengurangi sisa tagihan (di luar yang sudah masuk pengajuan pembayaran); kelebihannya
 * menjadi piutang ke pemasok (`credit_remaining`) yang bisa dipakai mengurangi tagihan lain atau diterima kembali sebagai uang. Barang bergudang keluar dari
 * stok pada harga pokok rata-rata (per jumlah, per nomor seri, atau per batch); selisih harga tagihan dengan harga pokok masuk ke selisih harga pembelian.
 * Retur bisa dibatalkan selama piutangnya belum dipakai.
 *
 * @property CarbonInterface $return_date
 * @property string $number
 * @property string $status
 * @property string|null $void_reason
 * @property float $subtotal
 * @property float $discount_total
 * @property float $total
 * @property float $tax_total
 * @property float $applied_total
 * @property float $receivable_total
 * @property float $credit_remaining
 * @property string $currency
 * @property float $exchange_rate
 */
class PurchaseReturn extends Model
{
    use Audited, HasCurrency, PricedDocument;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'return_date' => 'date', 'voided_at' => 'datetime', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float',
            'applied_total' => 'float', 'receivable_total' => 'float', 'credit_remaining' => 'float', 'exchange_rate' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $return) {
            $return->number = filled($return->number) ? $return->number : DocumentNumber::next('PRET', $return->return_date);
            $return->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<SupplierBill, $this> */
    public function bill(): BelongsTo
    {
        return $this->belongsTo(SupplierBill::class, 'supplier_bill_id');
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return HasMany<PurchaseReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReturnLine::class);
    }

    /** @return HasMany<PurchaseReturnCreditUse, $this> */
    public function creditUses(): HasMany
    {
        return $this->hasMany(PurchaseReturnCreditUse::class)->orderBy('used_on')->orderBy('id');
    }

    /**
     * Izin lihat diperiksa di rute; baris tidak dibatasi per pengguna.
     *
     * @param  Builder<PurchaseReturn>  $query
     * @return Builder<PurchaseReturn>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query;
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    public function creditUntouched(): bool
    {
        return abs($this->credit_remaining - $this->receivable_total) < 0.005;
    }

    /** Piutang ke pemasok yang masih bisa dipakai atau diterima kembali. */
    public static function supplierCredit(int $supplierId, string $currency = 'IDR'): float
    {
        return round((float) static::query()->where('supplier_id', $supplierId)->where('currency', $currency)->where('status', 'posted')->sum('credit_remaining'), 2);
    }

    /**
     * Jumlah yang masih bisa diretur per baris tagihan (retur yang dibatalkan tidak dihitung).
     *
     * @return array<int, float> id baris tagihan => sisa
     */
    public static function returnable(SupplierBill $bill): array
    {
        $returned = PurchaseReturnLine::query()->whereIn('supplier_bill_line_id', $bill->lines()->pluck('id'))
            ->whereHas('purchaseReturn', fn ($q) => $q->where('status', 'posted'))->selectRaw('supplier_bill_line_id, SUM(qty) as qty')->groupBy('supplier_bill_line_id')->pluck('qty', 'supplier_bill_line_id');

        return $bill->lines()->get()->mapWithKeys(fn (SupplierBillLine $l) => [$l->id => round($l->qty - (float) ($returned[$l->id] ?? 0), 2)])->all();
    }

    /**
     * @param  array<int, array{qty: float|int|string, restock?: bool, serials?: list<string>, batch_id?: int|string|null}>  $selection  id baris tagihan => jumlah retur, apakah barang keluar dari gudang, dan nomor seri atau batch bila dilacak
     */
    public static function record(SupplierBill $bill, CarbonInterface $date, string $reason, array $selection, ?int $warehouseId, User $by): self
    {
        return DB::transaction(function () use ($bill, $date, $reason, $selection, $warehouseId, $by) {
            $bill = SupplierBill::lockForUpdate()->findOrFail($bill->id);
            in_array($bill->status, ['open', 'hold'], true) || throw new DomainException('Hanya tagihan yang sudah dibukukan yang bisa diretur.');
            $date->lt($bill->bill_date) && throw new DomainException('Tanggal retur tidak boleh sebelum tanggal tagihan.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal retur tidak boleh di masa depan.');
            filled(trim($reason)) || throw new DomainException('Alasan retur wajib diisi.');

            $lines = $bill->lines()->with('orderLine.item')->get()->keyBy('id');
            $returnable = self::returnable($bill);
            $picked = [];
            foreach ($selection as $lineId => $row) {
                $qty = round((float) $row['qty'], 2);
                if ($qty <= 0) {
                    continue;
                }
                $line = $lines[(int) $lineId] ?? throw new DomainException('Baris tagihan tidak ditemukan.');
                $qty - $returnable[$line->id] > 0.005 && throw new DomainException("{$line->description}: jumlah retur melebihi sisa yang bisa diretur ({$returnable[$line->id]}).");
                $picked[] = [$line, $qty, (bool) ($row['restock'] ?? false), $row];
            }
            $picked || throw new DomainException('Pilih minimal satu barang yang diretur.');

            Stock::lockItems(array_map(fn ($p) => $p[0]->orderLine?->item_id, $picked));

            $return = static::create([
                'supplier_bill_id' => $bill->id, 'supplier_id' => $bill->supplier_id, 'return_date' => $date, 'reason' => trim($reason), 'warehouse_id' => $warehouseId, 'created_by' => $by->id,
                'currency' => $bill->currency, 'exchange_rate' => $bill->exchange_rate,
            ]);

            $out = [];
            foreach ($picked as [$line, $qty, $back, $row]) {
                $item = $line->orderLine?->item;
                $stocked = $item && $item->tracksStock();
                // Barang bergudang dari pesanan harus benar-benar keluar dari stok; retur hanya nilai akan membuat buku persediaan tidak cocok dengan stok.
                $stocked && ! $back && throw new DomainException("{$line->description}: barang bergudang harus dikeluarkan dari stok saat diretur.");
                $extra = ['restock' => $back, 'unit_cost' => 0.0, 'serials' => null, 'batch_id' => null];
                if ($back) {
                    $stocked || throw new DomainException("{$line->description}: bukan barang bergudang, tidak ada stok yang dikeluarkan.");
                    $warehouseId || throw new DomainException('Pilih gudang asal barang yang dikembalikan.');
                    $extra = array_merge($extra, self::checkStock($item, $qty, (int) $warehouseId, $row));
                }
                $created = $return->lines()->create([
                    'supplier_bill_line_id' => $line->id, 'item_id' => $item?->id, 'description' => $line->description, 'qty' => $qty, 'unit' => $line->unit, 'unit_price' => $line->unit_price,
                    'discount_pct' => $line->discount_pct, 'tax_rate' => $line->tax_rate,
                ] + $extra);
                $back && $out[] = [$item, $created];
            }

            $return->refresh();
            // Pembayaran yang sudah diajukan tapi belum disetujui tetap mengurangi sisa yang boleh dikreditkan.
            $reserved = (float) $bill->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'pending'))->sum('amount');
            $applied = round(min($return->total, max(0.0, $bill->outstanding() - $reserved)), 2);
            $receivable = round($return->total - $applied, 2);
            $return->update(['applied_total' => $applied, 'receivable_total' => $receivable, 'credit_remaining' => $receivable]);
            $applied > 0 && $bill->update(['paid_total' => round($bill->paid_total + $applied, 2)]);

            foreach ($out as [$item, $created]) {
                self::stockOut($item, $created, (int) $warehouseId, $by, $return);
            }

            Ledger::purchaseReturn($return);

            return $return;
        });
    }

    /**
     * Cek barang yang keluar dari gudang. Barang biasa: stok cukup. Bernomor seri: tiap nomor harus ada di gudang itu. Berbatch: batch harus punya stok cukup di gudang itu.
     * Harga pokoknya harga pokok rata-rata barang.
     *
     * @param  array<string, mixed>  $row
     * @return array{unit_cost: float, serials?: list<array{no: string, delivered_on: string|null, warranty_until: string|null}>, batch_id?: int}
     */
    private static function checkStock(Item $item, float $qty, int $warehouseId, array $row): array
    {
        $cost = round((float) $item->avg_cost, 2);

        if ($item->tracking === 'serial') {
            $numbers = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) $n), (array) ($row['serials'] ?? [])))));
            (floor($qty) === $qty && count($numbers) === (int) $qty) || throw new DomainException("{$item->name}: pilih {$qty} nomor seri berbeda yang dikembalikan.");
            $serials = [];
            foreach ($numbers as $number) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $number)->lockForUpdate()->first();
                ($serial && $serial->status === 'in_stock' && $serial->warehouse_id === $warehouseId) || throw new DomainException("Nomor seri {$number} tidak tersedia di gudang ini.");
                $serials[] = ['no' => $number, 'delivered_on' => null, 'warranty_until' => null];
            }

            return ['unit_cost' => $cost, 'serials' => $serials];
        }

        if ($item->tracking === 'batch') {
            $batchId = (int) ($row['batch_id'] ?? 0);
            $batchId > 0 || throw new DomainException("{$item->name}: pilih batch yang dikembalikan.");
            $item->batches()->whereKey($batchId)->exists() || throw new DomainException("{$item->name}: batch tidak ditemukan.");
            $item->onHand($warehouseId, $batchId) + 0.0001 < $qty && throw new DomainException("Stok batch {$item->name} di gudang ini tidak cukup (ada {$item->onHand($warehouseId, $batchId)}).");

            return ['unit_cost' => $cost, 'batch_id' => $batchId];
        }

        $item->onHand($warehouseId) + 0.0001 < $qty && throw new DomainException("Stok {$item->name} di gudang ini tidak cukup untuk diretur (ada {$item->onHand($warehouseId)}).");

        return ['unit_cost' => $cost];
    }

    /** Barang keluar dari gudang sesuai pelacakannya. */
    private static function stockOut(Item $item, PurchaseReturnLine $line, int $warehouseId, User $by, self $return): void
    {
        $note = "Retur {$return->number}";
        if ($item->tracking === 'serial') {
            foreach ((array) $line->serials as $snapshot) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $snapshot['no'])->firstOrFail();
                $serial->update(['status' => 'returned', 'warehouse_id' => null]);
                Stock::move($item, $warehouseId, -1, 'return', $by, $return, $line->unit_cost, null, $serial->id, $note);
            }

            return;
        }

        Stock::move($item, $warehouseId, -$line->qty, 'return', $by, $return, $line->unit_cost, $line->batch_id, null, $note);
    }

    /**
     * Batalkan retur: jurnalnya dibalik, kredit pada tagihan dicabut (tagihan kembali menunggu pembayaran), dan barang yang keluar masuk lagi ke gudang.
     * Ditolak bila piutangnya sudah dipakai atau diterima kembali, atau nomor serinya sudah berubah.
     */
    public function void(string $reason, User $by): void
    {
        filled(trim($reason)) || throw new DomainException('Alasan pembatalan wajib diisi.');

        DB::transaction(function () use ($reason, $by) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->id);
            $fresh->isPosted() || throw new DomainException('Retur ini sudah dibatalkan.');
            $fresh->creditUntouched() || throw new DomainException('Piutang ke pemasok dari retur ini sudah dipakai atau diterima kembali; tidak bisa dibatalkan.');
            $bill = SupplierBill::lockForUpdate()->findOrFail($fresh->supplier_bill_id);

            $lines = $fresh->lines()->where('restock', true)->get();
            Stock::lockItems($lines->pluck('item_id'));
            foreach ($lines as $line) {
                foreach ((array) $line->serials as $snapshot) {
                    $serial = StockSerial::query()->where('serial_no', $snapshot['no'])->where('item_id', $line->item_id)->lockForUpdate()->first();
                    ($serial && $serial->status === 'returned') || throw new DomainException("Nomor seri {$snapshot['no']} sudah berubah; retur tidak bisa dibatalkan.");
                }
            }
            foreach ($lines as $line) {
                self::stockBack(Item::query()->findOrFail($line->item_id), $line, $fresh, $by);
            }

            $fresh->update(['status' => 'void', 'void_reason' => trim($reason), 'voided_at' => now(), 'voided_by' => $by->id, 'credit_remaining' => 0]);
            $bill->update(['paid_total' => max(0.0, round($bill->paid_total - $fresh->applied_total, 2))]);
            Ledger::purchaseReturnVoid($fresh);
            $this->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Barang yang keluar lewat retur ini masuk lagi ke gudang. */
    private static function stockBack(Item $item, PurchaseReturnLine $line, self $return, User $by): void
    {
        $warehouseId = (int) $return->warehouse_id;
        $note = "Batal retur {$return->number}";
        if ($item->tracking === 'serial') {
            foreach ((array) $line->serials as $snapshot) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $snapshot['no'])->firstOrFail();
                $serial->update(['status' => 'in_stock', 'warehouse_id' => $warehouseId]);
                Stock::receiveCost($item, 1, $line->unit_cost);
                Stock::move($item, $warehouseId, 1, 'return', $by, $return, $line->unit_cost, null, $serial->id, $note);
            }

            return;
        }

        Stock::receiveCost($item, $line->qty, $line->unit_cost);
        Stock::move($item, $warehouseId, $line->qty, 'return', $by, $return, $line->unit_cost, $line->batch_id, null, $note);
    }

    /** Pakai piutang ke pemasok untuk mengurangi tagihan ini (retur tertua dulu): Dr utang usaha, Cr piutang ke pemasok. */
    public static function useCredit(SupplierBill $bill, float $amount, CarbonInterface $date, User $by): float
    {
        return DB::transaction(function () use ($bill, $amount, $date, $by) {
            $bill = SupplierBill::lockForUpdate()->findOrFail($bill->id);
            in_array($bill->status, ['open', 'hold'], true) || throw new DomainException('Hanya tagihan yang sudah dibukukan yang bisa dikurangi.');
            $date->lt($bill->bill_date) && throw new DomainException('Tanggal pemakaian tidak boleh sebelum tanggal tagihan.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal pemakaian tidak boleh di masa depan.');
            $amount = round($amount, 2);
            $amount > 0 || throw new DomainException('Jumlah harus lebih dari nol.');

            $returns = static::query()->where('supplier_id', $bill->supplier_id)->where('currency', $bill->currency)->where('status', 'posted')->where('credit_remaining', '>', 0)->orderBy('return_date')->orderBy('id')->lockForUpdate()->get();
            $available = round((float) $returns->sum('credit_remaining'), 2);
            $amount - $available > 0.005 && throw new DomainException('Piutang ke pemasok hanya '.Money::in($available, $bill->currency).'.');
            $reserved = (float) $bill->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'pending'))->sum('amount');
            $room = max(0.0, $bill->outstanding() - $reserved);
            $amount - $room > 0.005 && throw new DomainException('Jumlah melebihi sisa tagihan yang bisa dikurangi ('.Money::in($room, $bill->currency).').');

            $left = $amount;
            foreach ($returns as $return) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min($left, $return->credit_remaining), 2);
                $use = $return->creditUses()->create(['kind' => 'bill', 'supplier_bill_id' => $bill->id, 'amount' => $take, 'used_on' => $date, 'created_by' => $by->id]);
                $return->update(['credit_remaining' => round($return->credit_remaining - $take, 2)]);
                Ledger::purchaseCreditUse($use, $return);
                $left = round($left - $take, 2);
            }
            $bill->update(['paid_total' => round($bill->paid_total + $amount, 2)]);

            return $amount;
        });
    }

    /** Terima kembali piutang ke pemasok sebagai uang: Dr kas/bank, Cr piutang ke pemasok. */
    public function refund(float $amount, Account $account, CarbonInterface $date, User $by, ?float $rate = null): void
    {
        DB::transaction(function () use ($amount, $account, $date, $by, $rate) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->id);
            $fresh->isPosted() || throw new DomainException('Retur ini sudah dibatalkan.');
            $date->lt($fresh->return_date) && throw new DomainException('Tanggal penerimaan tidak boleh sebelum tanggal retur.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal penerimaan tidak boleh di masa depan.');
            $amount = round($amount, 2);
            ($amount > 0 && $amount - $fresh->credit_remaining <= 0.005) || throw new DomainException('Jumlah harus lebih dari nol dan tidak melebihi piutang ('.Money::in($fresh->credit_remaining, $fresh->currency).').');
            ($account->is_bank && $account->is_active) || throw new DomainException('Pilih akun kas atau bank yang aktif.');
            // Uang diterima dalam rupiah pada kurs hari itu; selisihnya dengan nilai buku piutang adalah selisih kurs terealisasi.
            $received = Fx::resolve($fresh->currency, $date, $rate);

            $use = $fresh->creditUses()->create(['kind' => 'refund', 'account_id' => $account->id, 'amount' => $amount, 'used_on' => $date, 'created_by' => $by->id, 'exchange_rate' => $received]);
            $fresh->update(['credit_remaining' => round($fresh->credit_remaining - $amount, 2)]);
            Ledger::purchaseCreditRefund($use, $fresh, $account);
            $this->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
