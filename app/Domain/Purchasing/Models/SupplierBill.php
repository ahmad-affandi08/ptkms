<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Accounting\Support\Fx;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCurrency;
use App\Models\Concerns\LocksRow;
use App\Models\Concerns\PricedDocument;
use App\Models\User;
use App\Support\Bell;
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
 * Tagihan pemasok (faktur pembelian). Dicocokkan tiga arah: pesanan pembelian, barang yang sudah diterima, dan tagihan.
 *
 * @property CarbonInterface $bill_date
 * @property CarbonInterface $due_date
 * @property float $subtotal
 * @property float $discount_total
 * @property float $tax_total
 * @property float $total
 * @property float $paid_total
 * @property string $currency
 * @property float $exchange_rate
 * @property float $variance
 * @property string $status
 */
class SupplierBill extends Model
{
    use Audited, HasCurrency, LocksRow, PricedDocument;

    public const STATUSES = ['draft' => 'Draf', 'hold' => 'Ditahan', 'open' => 'Terbuka', 'void' => 'Dibatalkan'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['bill_date' => 'date', 'due_date' => 'date', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'paid_total' => 'float', 'variance' => 'float', 'exchange_rate' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $bill) {
            $bill->bill_date ??= Biz::today();
            $bill->number = filled($bill->number) ? $bill->number : DocumentNumber::next('BILL', $bill->bill_date);
            $bill->due_date ??= $bill->bill_date->copy()->addDays((int) (Supplier::whereKey($bill->supplier_id)->value('payment_terms_days') ?? 30));
            $bill->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<PurchaseOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    /** @return HasMany<SupplierBillLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SupplierBillLine::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<SupplierPaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    /** @return HasMany<PurchaseReturn, $this> */
    public function returns(): HasMany
    {
        return $this->hasMany(PurchaseReturn::class);
    }

    public function outstanding(): float
    {
        return in_array($this->status, ['draft', 'void'], true) ? 0.0 : round($this->total - $this->paid_total, 2);
    }

    /** Sisa tagihan dalam rupiah menurut kurs tagihan (untuk umur utang dan total lintas mata uang). */
    public function outstandingBase(): float
    {
        return $this->toBase($this->outstanding());
    }

    /** draft | hold | void | paid | overdue | partial | unpaid */
    public function paymentStatus(): string
    {
        return match (true) {
            in_array($this->status, ['draft', 'hold', 'void'], true) => $this->status,
            $this->outstanding() <= 0 => 'paid',
            $this->due_date->lt(Biz::today()) => 'overdue',
            $this->paid_total > 0 => 'partial',
            default => 'unpaid',
        };
    }

    /** Draf tagihan dari barang yang sudah diterima tetapi belum ditagih, dengan harga pesanan; harga bisa diubah sesuai faktur pemasok sebelum diposting. */
    public static function fromOrder(PurchaseOrder $order, string $supplierInvoiceNo, User $by): self
    {
        in_array($order->status, ['approved', 'partial', 'received', 'closed'], true) || throw new DomainException('Pesanan belum menerima barang.');
        $order->lines()->get()->contains(fn (PurchaseOrderLine $l) => $l->remainingToBill() > 0) || throw new DomainException('Semua barang yang sudah diterima sudah ditagih.');

        return DB::transaction(function () use ($order, $supplierInvoiceNo, $by) {
            // Tagihan memakai mata uang pesanan; kurs tagihan = kurs hari ini bila ada, selain itu kurs pesanan.
            $rate = $order->isForeign() ? (Fx::rateOrNull($order->currency, Biz::today()) ?? $order->rateValue()) : 1.0;
            $bill = static::create(['supplier_id' => $order->supplier_id, 'purchase_order_id' => $order->id, 'supplier_invoice_no' => $supplierInvoiceNo, 'created_by' => $by->id, 'currency' => $order->currency, 'exchange_rate' => $rate]);
            foreach ($order->lines as $line) {
                $line->remainingToBill() > 0 && $bill->lines()->create([
                    'purchase_order_line_id' => $line->id, 'description' => $line->description, 'qty' => $line->remainingToBill(), 'unit' => $line->unit,
                    'unit_price' => $line->unit_price, 'discount_pct' => $line->discount_pct, 'tax_rate' => $line->tax_rate, 'sort' => $line->sort,
                ]);
            }

            return $bill->refresh();
        });
    }

    /**
     * Posting: mencocokkan jumlah dengan barang yang diterima dan harga dengan pesanan. Selisih harga di atas toleransi menahan tagihan
     * sampai pihak berwenang melepasnya; selisih jumlah (menagih lebih dari yang diterima) ditolak.
     */
    public function post(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Tagihan harus berstatus draf dan punya minimal satu baris.');
            $this->lines()->where('qty', '<=', 0)->exists() && throw new DomainException('Jumlah tiap baris harus lebih dari nol.');
            $this->total > 0 || throw new DomainException('Total tagihan harus lebih dari nol.');
            $this->order && $this->order->currency !== $this->currency && throw new DomainException('Mata uang tagihan harus sama dengan pesanan ('.$this->order->currency.').');

            $variance = 0.0;
            $baseline = 0.0;
            foreach ($this->lines()->whereNotNull('purchase_order_line_id')->get() as $line) {
                $orderLine = PurchaseOrderLine::lockForUpdate()->findOrFail($line->purchase_order_line_id);
                $orderLine->purchase_order_id === $this->purchase_order_id || throw new DomainException("{$line->description} bukan bagian dari pesanan {$this->order?->number}.");
                $line->qty - $orderLine->remainingToBill() > 0.005 && throw new DomainException("{$line->description}: ditagih {$line->qty}, padahal baru {$orderLine->remainingToBill()} yang diterima dan belum ditagih.");
                $variance += ($line->netUnit() - $orderLine->netUnit()) * $line->qty;
                $baseline += $orderLine->netUnit() * $line->qty;
                $orderLine->update(['qty_billed' => $orderLine->qty_billed + $line->qty]);
            }

            $held = $baseline > 0 && abs($variance) / $baseline * 100 > (float) PurchaseSettings::get('bill_tolerance_pct');
            $this->update([
                'status' => $held ? 'hold' : 'open', 'posted_by' => $by->id, 'variance' => round($variance, 2),
                'hold_reason' => $held ? sprintf('Harga berbeda %s%s dari pesanan %s.', $variance > 0 ? '+' : '', number_format($variance / $baseline * 100, 1, ',', '.').'%', $this->order?->number) : null,
            ]);

            Ledger::bill($this);

            $held && User::permission('hutang.setujui')->where('is_active', true)->whereKeyNot($by->id)->get()->each(
                fn (User $user) => Bell::send($user, 'Tagihan pemasok ditahan', "{$this->number} ({$this->supplier->name}): {$this->hold_reason}", route('admin.purchasing.supplier-bills.show', $this)),
            );
        });
    }

    public function canReleaseBy(User $user): bool
    {
        return $this->status === 'hold' && $user->can('hutang.setujui') && $this->posted_by !== $user->id;
    }

    public function release(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            ($this->canReleaseBy($by) && filled($note)) || throw new DomainException('Anda tidak berwenang melepas tagihan ini.');
            $this->update(['status' => 'open', 'released_by' => $by->id, 'hold_reason' => trim("{$this->hold_reason} Dilepas: $note")]);
        });
    }

    /** Tagihan yang belum dibayar sama sekali dan belum masuk pengajuan pembayaran dibatalkan; jumlah tertagih dikembalikan ke pesanan. */
    public function void(string $reason): void
    {
        filled($reason) || throw new DomainException('Alasan wajib diisi.');

        DB::transaction(function () use ($reason) {
            $this->lockFresh();
            (in_array($this->status, ['open', 'hold'], true) && $this->paid_total <= 0) || throw new DomainException('Tagihan sudah dibayar sebagian atau sudah dibatalkan.');
            $this->allocations()->whereHas('payment', fn ($q) => $q->where('status', 'pending'))->exists() && throw new DomainException('Tagihan ada dalam pengajuan pembayaran; batalkan pengajuannya dulu.');

            foreach ($this->lines()->whereNotNull('purchase_order_line_id')->get() as $line) {
                PurchaseOrderLine::whereKey($line->purchase_order_line_id)->decrement('qty_billed', $line->qty);
            }
            $this->update(['status' => 'void', 'void_reason' => $reason]);
            Ledger::billVoid($this);
        });
    }

    /**
     * Tagihan yang boleh dibayar: terbuka dan masih ada sisa.
     *
     * @param  Builder<SupplierBill>  $query
     * @return Builder<SupplierBill>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open')->whereColumn('paid_total', '<', 'total');
    }
}
