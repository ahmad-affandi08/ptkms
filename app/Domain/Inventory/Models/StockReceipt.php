<?php

namespace App\Domain\Inventory\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Support\Stock;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderLine;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonInterface $received_on
 */
class StockReceipt extends Model
{
    use Audited, LocksRow;

    public const STATUSES = ['draft' => 'Draf', 'posted' => 'Diposting'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['received_on' => 'date'];
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /** @return HasMany<StockReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockReceiptLine::class);
    }

    /** Memasukkan barang ke stok. Setelah diposting dokumen terkunci; salah input dikoreksi lewat penyesuaian stok. */
    public function post(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Dokumen kosong atau sudah diposting.');
            Stock::lockItems($this->lines()->pluck('item_id'));

            foreach ($this->lines()->with('item')->get() as $line) {
                $item = $line->item;
                $item->tracksStock() || throw new DomainException("{$item->name} adalah jasa dan tidak punya stok.");
                $qty = (float) $line->qty;
                $qty > 0 || throw new DomainException("Jumlah {$item->name} harus lebih dari nol.");
                $this->countAgainstOrder($line, $item, $qty);
                Stock::receiveCost($item, $qty, (float) $line->unit_cost);

                if ($item->tracking === 'serial') {
                    $serials = array_values(array_unique(array_filter(array_map('trim', $line->serials ?? []))));
                    (floor($qty) === $qty && count($serials) === (int) $qty) || throw new DomainException("{$item->name}: isi {$qty} nomor seri berbeda (satu per unit).");
                    foreach ($serials as $number) {
                        StockSerial::where('item_id', $item->id)->where('serial_no', $number)->exists() && throw new DomainException("Nomor seri {$number} sudah terdaftar untuk {$item->name}.");
                        $serial = StockSerial::create(['item_id' => $item->id, 'serial_no' => $number, 'warehouse_id' => $this->warehouse_id, 'status' => 'in_stock']);
                        Stock::move($item, $this->warehouse_id, 1, 'receipt', $by, $this, (float) $line->unit_cost, null, $serial->id);
                    }

                    continue;
                }

                $batchId = null;
                if ($item->tracking === 'batch') {
                    (filled($line->batch_no) && $line->expiry_date) || throw new DomainException("{$item->name}: nomor batch dan tanggal kedaluwarsa wajib diisi.");
                    $batchId = StockBatch::firstOrCreate(['item_id' => $item->id, 'batch_no' => $line->batch_no], ['expiry_date' => $line->expiry_date])->id;
                }
                Stock::move($item, $this->warehouse_id, $qty, 'receipt', $by, $this, (float) $line->unit_cost, $batchId);
            }
            $this->update(['status' => 'posted']);
            $this->purchaseOrder?->refreshStatus();
            Ledger::receipt($this);
        });
    }

    /** Barang dari pesanan pembelian: jumlah diterima tidak boleh melebihi sisa pesanan, dan hanya pesanan yang disetujui yang bisa menerima. */
    private function countAgainstOrder(StockReceiptLine $line, Item $item, float $qty): void
    {
        if (! $line->purchase_order_line_id) {
            return;
        }
        $order = $this->purchaseOrder;
        ($order && in_array($order->status, ['approved', 'partial'], true)) || throw new DomainException("Pesanan pembelian {$order?->number} tidak menerima barang (status: ".(PurchaseOrder::STATUSES[$order?->status] ?? '—').').');
        $orderLine = PurchaseOrderLine::lockForUpdate()->findOrFail($line->purchase_order_line_id);
        ($orderLine->purchase_order_id === $order->id && $orderLine->item_id === $item->id) || throw new DomainException("{$item->name} tidak ada di pesanan {$order->number}.");
        $qty - $orderLine->remainingToReceive() > 0.005 && throw new DomainException("{$item->name}: jumlah melebihi sisa pesanan ({$orderLine->remainingToReceive()}).");
        $orderLine->update(['qty_received' => $orderLine->qty_received + $qty]);
    }
}
