<?php

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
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
 * Retur penjualan (nota kredit) atas satu faktur. Nilainya mengurangi sisa tagihan faktur; kelebihan di atas sisa tagihan menjadi saldo kredit
 * pelanggan (`credit_remaining`) yang bisa dipakai membayar faktur lain atau dikembalikan. Barang yang kembali ke gudang menambah stok dengan harga pokok
 * saat dikirim: barang biasa per jumlah, bernomor seri per nomor seri (yang dikirim lewat faktur ini), berbatch per batch.
 * Retur bisa dibatalkan selama saldo kreditnya belum dipakai dan stok yang masuk masih ada.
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
 * @property float $deposit_total
 * @property float $credit_remaining
 * @property string $currency
 * @property float $exchange_rate
 */
class SalesReturn extends Model
{
    use Audited, HasCurrency, PricedDocument;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'return_date' => 'date', 'voided_at' => 'datetime', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float',
            'applied_total' => 'float', 'deposit_total' => 'float', 'credit_remaining' => 'float', 'exchange_rate' => 'float',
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

    /** @return HasMany<SalesReturnCreditUse, $this> */
    public function creditUses(): HasMany
    {
        return $this->hasMany(SalesReturnCreditUse::class)->orderBy('used_on')->orderBy('id');
    }

    /**
     * Retur mengikuti pembatasan faktur asalnya.
     *
     * @param  Builder<SalesReturn>  $query
     * @return Builder<SalesReturn>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('invoice', fn ($q) => $q->visibleTo($user));
    }

    public function isPosted(): bool
    {
        return $this->status === 'posted';
    }

    /** Saldo kredit belum tersentuh sama sekali: retur masih boleh dibatalkan. */
    public function creditUntouched(): bool
    {
        return abs($this->credit_remaining - $this->deposit_total) < 0.005;
    }

    /** Saldo kredit pelanggan yang masih bisa dipakai atau dikembalikan. */
    public static function customerCredit(int $customerId, string $currency = 'IDR'): float
    {
        return round((float) static::query()->where('customer_id', $customerId)->where('currency', $currency)->where('status', 'posted')->sum('credit_remaining'), 2);
    }

    /**
     * Jumlah yang masih bisa diretur per baris faktur: jumlah faktur dikurangi retur yang masih berlaku.
     *
     * @return array<int, float> id baris faktur => sisa
     */
    public static function returnable(Invoice $invoice): array
    {
        $returned = SalesReturnLine::query()->whereIn('invoice_line_id', $invoice->lines()->pluck('id'))
            ->whereHas('salesReturn', fn ($q) => $q->where('status', 'posted'))->selectRaw('invoice_line_id, SUM(qty) as qty')->groupBy('invoice_line_id')->pluck('qty', 'invoice_line_id');

        return $invoice->lines()->get()->mapWithKeys(fn (InvoiceLine $l) => [$l->id => round($l->qty - (float) ($returned[$l->id] ?? 0), 2)])->all();
    }

    /**
     * Pergerakan stok pengiriman faktur ini untuk satu barang.
     *
     * @return Builder<StockMovement>
     */
    private static function deliveryMoves(Invoice $invoice, Item $item): Builder
    {
        // Faktur tanpa surat jalan tidak punya pengiriman yang bisa ditelusuri.
        return StockMovement::query()->where('item_id', $item->id)->where('source_type', (new DeliveryOrder)->getMorphClass())->where('source_id', $invoice->delivery_order_id)
            ->when($invoice->delivery_order_id === null, fn ($q) => $q->whereRaw('1 = 0'));
    }

    /**
     * @param  array<int, array{qty: float|int|string, restock?: bool, serials?: list<string>, batch_id?: int|string|null}>  $selection  id baris faktur => jumlah retur, apakah barang kembali ke gudang, dan nomor seri atau batch bila dilacak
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
                $picked[] = [$line, $qty, (bool) ($row['restock'] ?? false), $row];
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
                'warehouse_id' => $warehouseId, 'created_by' => $by->id, 'currency' => $invoice->currency, 'exchange_rate' => $invoice->exchange_rate,
            ]);

            $stock = [];
            foreach ($picked as [$line, $qty, $back, $row]) {
                $item = $items[$line->id];
                $extra = ['restock' => $back, 'unit_cost' => 0.0, 'serials' => null, 'batch_id' => null];
                if ($back) {
                    ($item && $item->tracksStock()) || throw new DomainException("{$line->description}: bukan barang bergudang, tidak bisa dikembalikan ke stok.");
                    $warehouseId || throw new DomainException('Pilih gudang tujuan barang yang kembali.');
                    $extra = array_merge($extra, self::checkStock($invoice, $item, $qty, $row));
                }
                $created = $return->lines()->create([
                    'invoice_line_id' => $line->id, 'item_id' => $item?->id, 'description' => $line->description, 'qty' => $qty, 'unit' => $line->unit, 'unit_price' => $line->unit_price,
                    'discount_pct' => $line->discount_pct, 'tax_rate' => $line->tax_rate,
                ] + $extra);
                $back && $stock[] = [$item, $created];
            }

            $return->refresh();
            $applied = round(min($return->total, max(0.0, $invoice->outstanding())), 2);
            $deposit = round($return->total - $applied, 2);
            $return->update(['applied_total' => $applied, 'deposit_total' => $deposit, 'credit_remaining' => $deposit]);
            if ($applied > 0) {
                InvoicePayment::create(['invoice_id' => $invoice->id, 'sales_return_id' => $return->id, 'paid_on' => $date, 'amount' => $applied, 'method' => 'credit', 'reference' => $return->number, 'created_by' => $by->id]);
                $invoice->update(['paid_total' => round((float) $invoice->payments()->sum('amount'), 2)]);
            }

            foreach ($stock as [$item, $created]) {
                self::stockIn($item, $created, (int) $warehouseId, $by, $return);
            }

            Ledger::salesReturn($return);

            return $return;
        });
    }

    /**
     * Cek barang yang kembali ke gudang dan hitung harga pokoknya. Barang biasa: harga pokok saat dikirim. Bernomor seri: tiap nomor harus unit yang
     * dikirim lewat faktur ini ke pelanggan ini dan belum kembali. Berbatch: batch harus pernah dikirim lewat faktur ini dengan sisa yang cukup.
     *
     * @param  array<string, mixed>  $row
     * @return array{unit_cost: float, serials?: list<array{no: string, delivered_on: string|null, warranty_until: string|null}>, batch_id?: int}
     */
    private static function checkStock(Invoice $invoice, Item $item, float $qty, array $row): array
    {
        $moves = self::deliveryMoves($invoice, $item);

        if ($item->tracking === 'serial') {
            $numbers = array_values(array_unique(array_filter(array_map(fn ($n) => trim((string) $n), (array) ($row['serials'] ?? [])))));
            (floor($qty) === $qty && count($numbers) === (int) $qty) || throw new DomainException("{$item->name}: pilih {$qty} nomor seri berbeda yang dikembalikan.");
            $serials = [];
            $cost = 0.0;
            foreach ($numbers as $number) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $number)->lockForUpdate()->first();
                ($serial && $serial->status === 'sold' && $serial->customer_id === $invoice->customer_id) || throw new DomainException("Nomor seri {$number} bukan unit yang sedang di tangan pelanggan ini.");
                $moved = (clone $moves)->where('serial_id', $serial->id)->first() ?? throw new DomainException("Nomor seri {$number} tidak dikirim lewat faktur ini.");
                $cost += $moved->unit_cost ?? 0.0;
                $serials[] = ['no' => $number, 'delivered_on' => $serial->delivered_on?->toDateString(), 'warranty_until' => $serial->warranty_until?->toDateString()];
            }

            return ['unit_cost' => round($cost / count($numbers), 2), 'serials' => $serials];
        }

        if ($item->tracking === 'batch') {
            $batchId = (int) ($row['batch_id'] ?? 0);
            $batchId > 0 || throw new DomainException("{$item->name}: pilih batch yang dikembalikan.");
            $delivered = -(float) (clone $moves)->where('batch_id', $batchId)->sum('qty');
            $delivered > 0 || throw new DomainException("{$item->name}: batch itu tidak dikirim lewat faktur ini.");
            $returned = (float) StockMovement::query()->where('item_id', $item->id)->where('batch_id', $batchId)->where('type', 'return')->where('source_type', (new self)->getMorphClass())
                ->whereIn('source_id', static::query()->where('invoice_id', $invoice->id)->where('status', 'posted')->pluck('id'))->sum('qty');
            $qty - ($delivered - $returned) > 0.0001 && throw new DomainException("{$item->name}: batch itu hanya tersisa ".($delivered - $returned).' yang bisa dikembalikan.');

            return ['unit_cost' => round((float) ((clone $moves)->where('batch_id', $batchId)->avg('unit_cost') ?: $item->avg_cost), 2), 'batch_id' => $batchId];
        }

        return ['unit_cost' => round((float) ($moves->avg('unit_cost') ?: $item->avg_cost), 2)];
    }

    /** Barang masuk kembali ke gudang sesuai pelacakannya. */
    private static function stockIn(Item $item, SalesReturnLine $line, int $warehouseId, User $by, self $return): void
    {
        $note = "Retur {$return->number}";
        if ($item->tracking === 'serial') {
            foreach ((array) $line->serials as $snapshot) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $snapshot['no'])->firstOrFail();
                $serial->update(['status' => 'in_stock', 'warehouse_id' => $warehouseId, 'customer_id' => null, 'delivered_on' => null, 'warranty_until' => null]);
                Stock::receiveCost($item, 1, $line->unit_cost);
                Stock::move($item, $warehouseId, 1, 'return', $by, $return, $line->unit_cost, null, $serial->id, $note);
            }

            return;
        }

        Stock::receiveCost($item, $line->qty, $line->unit_cost);
        Stock::move($item, $warehouseId, $line->qty, 'return', $by, $return, $line->unit_cost, $line->batch_id, null, $note);
    }

    /**
     * Batalkan retur: jurnalnya dibalik, kredit pada faktur dicabut (faktur kembali menunggu pembayaran), dan stok yang masuk dikeluarkan lagi.
     * Ditolak bila saldo kreditnya sudah dipakai atau dikembalikan, atau barangnya sudah keluar dari gudang (terjual lagi).
     */
    public function void(string $reason, User $by): void
    {
        filled(trim($reason)) || throw new DomainException('Alasan pembatalan wajib diisi.');

        DB::transaction(function () use ($reason, $by) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->id);
            $fresh->isPosted() || throw new DomainException('Retur ini sudah dibatalkan.');
            $fresh->creditUntouched() || throw new DomainException('Saldo kredit retur ini sudah dipakai atau dikembalikan; tidak bisa dibatalkan.');
            $invoice = Invoice::lockForUpdate()->findOrFail($fresh->invoice_id);

            $lines = $fresh->lines()->where('restock', true)->get();
            Stock::lockItems($lines->pluck('item_id'));
            foreach ($lines as $line) {
                self::stockOut($line, $fresh, $by, check: true);
            }
            foreach ($lines as $line) {
                self::stockOut($line, $fresh, $by, check: false);
            }

            $fresh->update(['status' => 'void', 'void_reason' => trim($reason), 'voided_at' => now(), 'voided_by' => $by->id, 'credit_remaining' => 0]);
            InvoicePayment::query()->where('sales_return_id', $fresh->id)->where('method', 'credit')->delete();
            $invoice->update(['paid_total' => round((float) $invoice->payments()->sum('amount'), 2)]);
            Ledger::salesReturnVoid($fresh);
            $this->setRawAttributes($fresh->getAttributes(), true);
        });
    }

    /** Keluarkan lagi stok yang masuk lewat retur ini; `check` hanya memeriksa agar pembatalan gagal tanpa setengah jalan. */
    private static function stockOut(SalesReturnLine $line, self $return, User $by, bool $check): void
    {
        $item = Item::query()->findOrFail($line->item_id);
        $warehouseId = (int) $return->warehouse_id;
        $note = "Batal retur {$return->number}";

        if ($item->tracking === 'serial') {
            foreach ((array) $line->serials as $snapshot) {
                $serial = StockSerial::query()->where('item_id', $item->id)->where('serial_no', $snapshot['no'])->lockForUpdate()->firstOrFail();
                ($serial->status === 'in_stock' && $serial->warehouse_id === $warehouseId) || throw new DomainException("Nomor seri {$snapshot['no']} sudah tidak ada di gudang; retur tidak bisa dibatalkan.");
                if (! $check) {
                    $serial->update(['status' => 'sold', 'warehouse_id' => null, 'customer_id' => $return->customer_id, 'delivered_on' => $snapshot['delivered_on'], 'warranty_until' => $snapshot['warranty_until']]);
                    Stock::move($item, $warehouseId, -1, 'return', $by, $return, $line->unit_cost, null, $serial->id, $note);
                }
            }

            return;
        }

        $item->onHand($warehouseId, $line->batch_id) + 0.0001 < $line->qty && throw new DomainException("Stok {$item->name} di gudang tidak cukup untuk dikeluarkan lagi; retur tidak bisa dibatalkan.");
        $check || Stock::move($item, $warehouseId, -$line->qty, 'return', $by, $return, $line->unit_cost, $line->batch_id, null, $note);
    }

    /**
     * Pakai saldo kredit pelanggan untuk membayar faktur ini (retur tertua dulu): Dr saldo kredit pelanggan, Cr piutang.
     */
    public static function useCredit(Invoice $invoice, float $amount, CarbonInterface $date, User $by): float
    {
        return DB::transaction(function () use ($invoice, $amount, $date, $by) {
            $invoice = Invoice::lockForUpdate()->findOrFail($invoice->id);
            $invoice->status === 'issued' || throw new DomainException('Faktur dibatalkan.');
            $date->lt($invoice->invoice_date) && throw new DomainException('Tanggal pemakaian tidak boleh sebelum tanggal faktur.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal pemakaian tidak boleh di masa depan.');
            $amount = round($amount, 2);
            $amount > 0 || throw new DomainException('Jumlah harus lebih dari nol.');

            $returns = static::query()->where('customer_id', $invoice->customer_id)->where('currency', $invoice->currency)->where('status', 'posted')->where('credit_remaining', '>', 0)->orderBy('return_date')->orderBy('id')->lockForUpdate()->get();
            $available = round((float) $returns->sum('credit_remaining'), 2);
            $amount - $available > 0.005 && throw new DomainException('Saldo kredit pelanggan hanya '.Money::in($available, $invoice->currency).'.');
            $amount - $invoice->outstanding() > 0.005 && throw new DomainException('Jumlah melebihi sisa tagihan ('.Money::in($invoice->outstanding(), $invoice->currency).').');

            $left = $amount;
            foreach ($returns as $return) {
                if ($left <= 0.004) {
                    break;
                }
                $take = round(min($left, $return->credit_remaining), 2);
                $payment = InvoicePayment::create(['invoice_id' => $invoice->id, 'sales_return_id' => $return->id, 'paid_on' => $date, 'amount' => $take, 'method' => 'credit_use', 'reference' => $return->number, 'created_by' => $by->id]);
                $use = $return->creditUses()->create(['kind' => 'invoice', 'invoice_id' => $invoice->id, 'invoice_payment_id' => $payment->id, 'amount' => $take, 'used_on' => $date, 'created_by' => $by->id]);
                $return->update(['credit_remaining' => round($return->credit_remaining - $take, 2)]);
                Ledger::salesCreditUse($use, $return);
                $left = round($left - $take, 2);
            }
            $invoice->update(['paid_total' => round((float) $invoice->payments()->sum('amount'), 2)]);

            return $amount;
        });
    }

    /** Kembalikan saldo kredit ke pelanggan sebagai uang: Dr saldo kredit pelanggan, Cr kas/bank. */
    public function refund(float $amount, Account $account, CarbonInterface $date, User $by, ?float $rate = null): void
    {
        DB::transaction(function () use ($amount, $account, $date, $by, $rate) {
            $fresh = static::query()->lockForUpdate()->findOrFail($this->id);
            $fresh->isPosted() || throw new DomainException('Retur ini sudah dibatalkan.');
            $date->lt($fresh->return_date) && throw new DomainException('Tanggal pengembalian tidak boleh sebelum tanggal retur.');
            $date->gt(Biz::today()) && throw new DomainException('Tanggal pengembalian tidak boleh di masa depan.');
            $amount = round($amount, 2);
            ($amount > 0 && $amount - $fresh->credit_remaining <= 0.005) || throw new DomainException('Jumlah harus lebih dari nol dan tidak melebihi saldo kredit ('.Money::in($fresh->credit_remaining, $fresh->currency).').');
            ($account->is_bank && $account->is_active) || throw new DomainException('Pilih akun kas atau bank yang aktif.');
            // Uang keluar dalam rupiah pada kurs hari itu; selisihnya dengan nilai buku saldo kredit adalah selisih kurs terealisasi.
            $paid = Fx::resolve($fresh->currency, $date, $rate);

            $use = $fresh->creditUses()->create(['kind' => 'refund', 'account_id' => $account->id, 'amount' => $amount, 'used_on' => $date, 'created_by' => $by->id, 'exchange_rate' => $paid]);
            $fresh->update(['credit_remaining' => round($fresh->credit_remaining - $amount, 2)]);
            Ledger::salesCreditRefund($use, $fresh, $account);
            $this->setRawAttributes($fresh->getAttributes(), true);
        });
    }
}
