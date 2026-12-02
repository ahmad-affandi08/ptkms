<?php

namespace App\Models;

use App\Models\Concerns\Audited;
use App\Support\Stock\Stock;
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
    use Audited;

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

    /** @return HasMany<StockReceiptLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(StockReceiptLine::class);
    }

    /** Memasukkan barang ke stok. Setelah diposting dokumen terkunci; salah input dikoreksi lewat penyesuaian stok. */
    public function post(User $by): void
    {
        ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Dokumen kosong atau sudah diposting.');

        DB::transaction(function () use ($by) {
            foreach ($this->lines()->with('item')->get() as $line) {
                $item = $line->item;
                $item->tracksStock() || throw new DomainException("{$item->name} adalah jasa dan tidak punya stok.");
                $qty = (float) $line->qty;
                $qty > 0 || throw new DomainException("Jumlah {$item->name} harus lebih dari nol.");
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
        });
    }
}
