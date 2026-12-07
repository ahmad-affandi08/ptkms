<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Support\Stock;
use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedDocument;
use App\Models\User;
use App\Support\Biz;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Retur pembelian (nota debit) atas satu tagihan pemasok. Tidak diubah atau dibatalkan setelah dicatat.
 * Nilainya mengurangi sisa tagihan (di luar yang sudah masuk pengajuan pembayaran); kelebihannya menjadi piutang ke pemasok.
 * Barang bergudang keluar dari stok pada harga pokok rata-rata; selisih harga tagihan dengan harga pokok masuk ke selisih harga pembelian.
 *
 * @property CarbonInterface $return_date
 * @property string $number
 * @property float $subtotal
 * @property float $discount_total
 * @property float $total
 * @property float $tax_total
 * @property float $applied_total
 * @property float $receivable_total
 */
class PurchaseReturn extends Model
{
    use Audited, PricedDocument;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'return_date' => 'date', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'applied_total' => 'float', 'receivable_total' => 'float',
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

    /**
     * Jumlah yang masih bisa diretur per baris tagihan.
     *
     * @return array<int, float> id baris tagihan => sisa
     */
    public static function returnable(SupplierBill $bill): array
    {
        $returned = PurchaseReturnLine::query()->whereIn('supplier_bill_line_id', $bill->lines()->pluck('id'))->selectRaw('supplier_bill_line_id, SUM(qty) as qty')->groupBy('supplier_bill_line_id')->pluck('qty', 'supplier_bill_line_id');

        return $bill->lines()->get()->mapWithKeys(fn (SupplierBillLine $l) => [$l->id => round($l->qty - (float) ($returned[$l->id] ?? 0), 2)])->all();
    }

    /**
     * @param  array<int, array{qty: float|int|string, restock?: bool}>  $selection  id baris tagihan => jumlah retur dan apakah barang keluar dari gudang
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
                $picked[] = [$line, $qty, (bool) ($row['restock'] ?? false)];
            }
            $picked || throw new DomainException('Pilih minimal satu barang yang diretur.');

            Stock::lockItems(array_map(fn ($p) => $p[0]->orderLine?->item_id, $picked));

            $return = static::create([
                'supplier_bill_id' => $bill->id, 'supplier_id' => $bill->supplier_id, 'return_date' => $date, 'reason' => trim($reason), 'warehouse_id' => $warehouseId, 'created_by' => $by->id,
            ]);

            $out = [];
            foreach ($picked as [$line, $qty, $back]) {
                $item = $line->orderLine?->item;
                $stocked = $item && $item->tracksStock();
                // Barang bergudang dari pesanan harus benar-benar keluar dari stok; retur hanya nilai akan membuat buku persediaan tidak cocok dengan stok.
                $stocked && ! $back && throw new DomainException("{$line->description}: barang bergudang harus dikeluarkan dari stok saat diretur.");
                $cost = 0.0;
                if ($back) {
                    $stocked || throw new DomainException("{$line->description}: bukan barang bergudang, tidak ada stok yang dikeluarkan.");
                    $item->tracking === 'none' || throw new DomainException("{$item->name} dilacak dengan nomor seri/batch; keluarkan dari stok lewat Penyesuaian Stok, lalu retur ini tidak bisa dipakai untuk barang itu.");
                    $warehouseId || throw new DomainException('Pilih gudang asal barang yang dikembalikan.');
                    $item->onHand($warehouseId) + 0.0001 < $qty && throw new DomainException("Stok {$item->name} di gudang ini tidak cukup untuk diretur (ada {$item->onHand($warehouseId)}).");
                    $cost = (float) $item->avg_cost;
                }
                $row = $return->lines()->create([
                    'supplier_bill_line_id' => $line->id, 'item_id' => $item?->id, 'description' => $line->description, 'qty' => $qty, 'unit' => $line->unit, 'unit_price' => $line->unit_price,
                    'discount_pct' => $line->discount_pct, 'tax_rate' => $line->tax_rate, 'restock' => $back, 'unit_cost' => $cost,
                ]);
                $back && $out[] = [$item, $row];
            }

            $return->refresh();
            // Pembayaran yang sudah diajukan tapi belum disetujui tetap mengurangi sisa yang boleh dikreditkan.
            $reserved = (float) $bill->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'pending'))->sum('amount');
            $applied = round(min($return->total, max(0.0, $bill->outstanding() - $reserved)), 2);
            $return->update(['applied_total' => $applied, 'receivable_total' => round($return->total - $applied, 2)]);
            $applied > 0 && $bill->update(['paid_total' => round($bill->paid_total + $applied, 2)]);

            foreach ($out as [$item, $row]) {
                Stock::move($item, (int) $warehouseId, -$row->qty, 'return', $by, $return, $row->unit_cost, null, null, "Retur {$return->number}");
            }

            Ledger::purchaseReturn($return);

            return $return;
        });
    }
}
