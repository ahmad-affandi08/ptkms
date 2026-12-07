<?php

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Models\StockMovement;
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
 * Retur penjualan (nota kredit) atas satu faktur. Tidak diubah atau dibatalkan setelah dicatat; koreksi lewat faktur baru.
 * Nilainya mengurangi sisa tagihan faktur; kelebihan di atas sisa tagihan menjadi saldo kredit pelanggan (utang ke pelanggan).
 * Barang yang kembali ke gudang (hanya barang tanpa pelacakan nomor seri/batch) menambah stok dengan harga pokok saat dikirim.
 *
 * @property CarbonInterface $return_date
 * @property string $number
 * @property float $subtotal
 * @property float $discount_total
 * @property float $total
 * @property float $tax_total
 * @property float $applied_total
 * @property float $deposit_total
 */
class SalesReturn extends Model
{
    use Audited, PricedDocument;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'return_date' => 'date', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'applied_total' => 'float', 'deposit_total' => 'float',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $return) {
            $return->number = filled($return->number) ? $return->number : DocumentNumber::next('RET', $return->return_date);
            $return->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return HasMany<SalesReturnLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesReturnLine::class);
    }

    /**
     * Jumlah yang masih bisa diretur per baris faktur: jumlah faktur dikurangi retur yang sudah dicatat.
     *
     * @return array<int, float> id baris faktur => sisa
     */
    public static function returnable(Invoice $invoice): array
    {
        $returned = SalesReturnLine::query()->whereIn('invoice_line_id', $invoice->lines()->pluck('id'))->selectRaw('invoice_line_id, SUM(qty) as qty')->groupBy('invoice_line_id')->pluck('qty', 'invoice_line_id');

        return $invoice->lines()->get()->mapWithKeys(fn (InvoiceLine $l) => [$l->id => round($l->qty - (float) ($returned[$l->id] ?? 0), 2)])->all();
    }

    /**
     * @param  array<int, array{qty: float|int|string, restock?: bool}>  $selection  id baris faktur => jumlah retur dan apakah barang kembali ke gudang
     */
    public static function record(Invoice $invoice, CarbonInterface $date, string $reason, array $selection, ?int $warehouseId, User $by): self
    {
        return DB::transaction(function () use ($invoice, $date, $reason, $selection, $warehouseId, $by) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $invoice->status === 'issued' || throw new DomainException('Faktur dibatalkan; tidak bisa diretur.');
            $date->lt($invoice->invoice_date) && throw new DomainException('Tanggal retur tidak boleh sebelum tanggal faktur.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal retur tidak boleh di masa depan.');
            filled(trim($reason)) || throw new DomainException('Alasan retur wajib diisi.');

            $lines = $invoice->lines()->get()->keyBy('id');
            $returnable = self::returnable($invoice);
            $picked = [];
            foreach ($selection as $lineId => $row) {
                $qty = round((float) $row['qty'], 2);
                if ($qty <= 0) {
                    continue;
                }
                $line = $lines[(int) $lineId] ?? throw new DomainException('Baris faktur tidak ditemukan.');
                $qty - $returnable[$line->id] > 0.005 && throw new DomainException("{$line->description}: jumlah retur melebihi sisa yang bisa diretur ({$returnable[$line->id]}).");
                $picked[] = [$line, $qty, (bool) ($row['restock'] ?? false)];
            }
            $picked || throw new DomainException('Pilih minimal satu barang yang diretur.');

            $items = [];
            foreach ($picked as [$line]) {
                $orderLine = $line->sales_order_line_id ? SalesOrderLine::query()->find($line->sales_order_line_id) : null;
                $items[$line->id] = $orderLine?->item_id ? $orderLine->item()->first() : null;
            }
            Stock::lockItems(array_map(fn ($i) => $i?->id, $items));

            $return = static::create([
                'invoice_id' => $invoice->id, 'customer_id' => $invoice->customer_id, 'return_date' => $date, 'reason' => trim($reason),
                'warehouse_id' => $warehouseId, 'created_by' => $by->id,
            ]);

            $restock = [];
            foreach ($picked as [$line, $qty, $back]) {
                $item = $items[$line->id];
                $cost = 0.0;
                if ($back) {
                    ($item && $item->tracksStock()) || throw new DomainException("{$line->description}: bukan barang bergudang, tidak bisa dikembalikan ke stok.");
                    $item->tracking === 'none' || throw new DomainException("{$item->name} dilacak dengan nomor seri/batch; catat barang kembalinya lewat Penerimaan Barang atau Penyesuaian Stok, retur ini hanya untuk nilainya.");
                    $warehouseId || throw new DomainException('Pilih gudang tujuan barang yang kembali.');
                    $cost = (float) (StockMovement::query()->where('item_id', $item->id)->where('source_type', (new DeliveryOrder)->getMorphClass())->where('source_id', $invoice->delivery_order_id)->avg('unit_cost') ?: $item->avg_cost);
                }
                $row = $return->lines()->create([
                    'invoice_line_id' => $line->id, 'item_id' => $item?->id, 'description' => $line->description, 'qty' => $qty, 'unit' => $line->unit, 'unit_price' => $line->unit_price,
                    'discount_pct' => $line->discount_pct, 'tax_rate' => $line->tax_rate, 'restock' => $back, 'unit_cost' => $cost,
                ]);
                $back && $restock[] = [$item, $row];
            }

            $return->refresh();
            $applied = round(min($return->total, max(0.0, $invoice->outstanding())), 2);
            $return->update(['applied_total' => $applied, 'deposit_total' => round($return->total - $applied, 2)]);
            if ($applied > 0) {
                InvoicePayment::create(['invoice_id' => $invoice->id, 'sales_return_id' => $return->id, 'paid_on' => $date, 'amount' => $applied, 'method' => 'credit', 'reference' => $return->number, 'created_by' => $by->id]);
                $invoice->update(['paid_total' => round((float) $invoice->payments()->sum('amount'), 2)]);
            }

            foreach ($restock as [$item, $row]) {
                Stock::receiveCost($item, $row->qty, $row->unit_cost);
                Stock::move($item, (int) $warehouseId, $row->qty, 'return', $by, $return, $row->unit_cost, null, null, "Retur {$return->number}");
            }

            Ledger::salesReturn($return);

            return $return;
        });
    }
}
