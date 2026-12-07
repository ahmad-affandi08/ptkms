<?php

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Biz;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonInterface $delivery_date
 */
class DeliveryOrder extends Model
{
    use Audited, LocksRow;

    public const STATUSES = ['draft' => 'Draf', 'shipped' => 'Terkirim'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['delivery_date' => 'date'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $delivery) {
            $delivery->delivery_date ??= Biz::today();
            $delivery->number = filled($delivery->number) ? $delivery->number : DocumentNumber::next('SJ', $delivery->delivery_date);
            $delivery->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return HasMany<DeliveryOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(DeliveryOrderLine::class);
    }

    /**
     * Mengirim barang: stok keluar (batch dengan kedaluwarsa terdekat lebih dulu), nomor seri menjadi terjual dengan garansi,
     * dan pesanan diperbarui. Semua atau tidak sama sekali.
     */
    public function ship(User $by): void
    {
        DB::transaction(function () use ($by) {
            // Dikunci dulu: klik ganda tidak mengirim dua kali, dan barang dikunci sebelum cek stok dan harga pokok dibaca.
            $this->lockFresh();
            ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Surat jalan kosong atau sudah dikirim.');
            in_array($this->order->refresh()->status, ['confirmed', 'partial'], true) || throw new DomainException('Pesanan tidak bisa dikirim (sudah selesai atau dibatalkan).');
            Stock::lockItems($this->lines()->pluck('item_id'));

            foreach ($this->lines()->with(['orderLine', 'item'])->get() as $line) {
                $orderLine = SalesOrderLine::lockForUpdate()->findOrFail($line->sales_order_line_id);
                $qty = (float) $line->qty;
                $qty > 0 || throw new DomainException('Jumlah kirim harus lebih dari nol.');
                $qty - $orderLine->remainingToDeliver() > 0.0001 && throw new DomainException("{$orderLine->description}: jumlah kirim melebihi sisa pesanan ({$orderLine->remainingToDeliver()}).");

                $item = $line->item;
                if ($item && $item->tracksStock()) {
                    $this->issue($line, $item, $qty, $by);
                }
                $orderLine->update(['qty_delivered' => $orderLine->qty_delivered + $qty]);
            }
            $this->update(['status' => 'shipped']);
            $this->order->refreshStatus();
            Ledger::delivery($this);
        });
    }

    private function issue(DeliveryOrderLine $line, Item $item, float $qty, User $by): void
    {
        if ($item->tracking === 'serial') {
            $numbers = array_values(array_unique(array_filter(array_map('trim', $line->serials ?? []))));
            (floor($qty) === $qty && count($numbers) === (int) $qty) || throw new DomainException("{$item->name}: pilih {$qty} nomor seri berbeda.");
            foreach ($numbers as $number) {
                $serial = StockSerial::where('item_id', $item->id)->where('serial_no', $number)->lockForUpdate()->first();
                ($serial && $serial->status === 'in_stock' && $serial->warehouse_id === $this->warehouse_id) || throw new DomainException("Nomor seri {$number} tidak tersedia di gudang ini.");
                $serial->update([
                    'status' => 'sold', 'customer_id' => $this->order->customer_id, 'delivered_on' => $this->delivery_date,
                    'warranty_until' => $item->warranty_months ? $this->delivery_date->copy()->addMonths($item->warranty_months) : null,
                ]);
                Stock::move($item, $this->warehouse_id, -1, 'delivery', $by, $this, $item->avg_cost, null, $serial->id);
            }

            return;
        }

        if ($item->tracking === 'batch') {
            foreach (Stock::allocateBatches($item, $this->warehouse_id, $qty, $line->batch_id) as $part) {
                Stock::move($item, $this->warehouse_id, -$part['qty'], 'delivery', $by, $this, $item->avg_cost, $part['batch']->id);
            }

            return;
        }

        $item->onHand($this->warehouse_id) + 0.0001 < $qty && throw new DomainException("Stok {$item->name} tidak cukup di gudang ini (ada {$item->onHand($this->warehouse_id)}).");
        Stock::move($item, $this->warehouse_id, -$qty, 'delivery', $by, $this, $item->avg_cost);
    }

    /**
     * @param  Builder<DeliveryOrder>  $query
     * @return Builder<DeliveryOrder>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->canAny(['pengiriman.kelola', 'faktur.kelola', 'stok.lihat']) ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return $ids === null ? $query : $query->whereHas('order', fn ($o) => $o->whereIn('owner_id', $ids));
    }
}
