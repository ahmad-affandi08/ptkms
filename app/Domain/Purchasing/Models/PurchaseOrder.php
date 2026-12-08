<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Accounting\Support\Fx;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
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
 * @property CarbonInterface $order_date
 * @property CarbonInterface|null $expected_date
 * @property CarbonInterface|null $approved_at
 * @property float $subtotal
 * @property float $discount_total
 * @property float $tax_total
 * @property float $total
 * @property string $currency
 * @property float $exchange_rate
 * @property string $status
 */
class PurchaseOrder extends Model
{
    use Audited, HasCurrency, LocksRow, PricedDocument;

    public const STATUSES = [
        'draft' => 'Draf', 'pending_approval' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'partial' => 'Diterima sebagian',
        'received' => 'Diterima lengkap', 'closed' => 'Ditutup', 'cancelled' => 'Dibatalkan',
    ];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'expected_date' => 'date', 'approved_at' => 'datetime', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'exchange_rate' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $order) {
            $order->order_date ??= Biz::today();
            $order->number = filled($order->number) ? $order->number : DocumentNumber::next('PO', $order->order_date);
            $order->created_by ??= auth()->user()?->id;
            $order->terms ??= PurchaseSettings::get('terms');
        });
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<Warehouse, $this> */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<PurchaseOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseOrderLine::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<StockReceipt, $this> */
    public function receipts(): HasMany
    {
        return $this->hasMany(StockReceipt::class);
    }

    /** @return HasMany<SupplierBill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    /**
     * Pesanan yang boleh dilihat pengguna (layar dan PDF): pemegang izin pembelian melihat semua, yang lain tidak satu pun.
     *
     * @param  Builder<PurchaseOrder>  $query
     * @return Builder<PurchaseOrder>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->canAny(['pembelian.lihat', 'pembelian.kelola', 'pembelian.setujui']) ? $query : $query->whereRaw('1 = 0');
    }

    public function needsApproval(): bool
    {
        // Batas persetujuan dalam rupiah: pesanan valuta asing dibandingkan dengan nilainya dalam rupiah.
        return $this->toBase($this->total) > (float) PurchaseSettings::get('po_approval_threshold');
    }

    public function canDecideBy(User $user): bool
    {
        return $this->status === 'pending_approval' && $user->can('pembelian.setujui') && $this->created_by !== $user->id;
    }

    /** Pesanan kecil langsung disetujui; di atas batas, kecuali yang mengajukan berwenang, menunggu pemberi persetujuan lain. */
    public function submit(User $by): void
    {
        $ok = DB::transaction(function () use ($by) {
            $this->lockFresh();
            ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Pesanan harus berstatus draf dan punya minimal satu baris.');
            $this->lines()->where('qty', '<=', 0)->exists() && throw new DomainException('Jumlah tiap baris harus lebih dari nol.');
            $this->supplier->is_active || throw new DomainException('Pemasok tidak aktif.');

            $ok = ! $this->needsApproval() || $by->can('pembelian.setujui');
            $this->update(['status' => $ok ? 'approved' : 'pending_approval', 'approved_by' => $ok && $this->needsApproval() ? $by->id : null, 'approved_at' => $ok && $this->needsApproval() ? now() : null, 'approval_note' => null]);

            return $ok;
        });

        $ok || User::permission('pembelian.setujui')->where('is_active', true)->whereKeyNot($by->id)->get()->each(
            fn (User $user) => Bell::send($user, 'Pesanan pembelian butuh persetujuan', "{$this->number} ({$this->supplier->name}).", route('admin.purchasing.purchase-orders.show', $this)),
        );
    }

    public function approve(User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Anda tidak berwenang menyetujui pesanan ini (mungkin sudah diputuskan).');
            $this->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'approval_note' => $note]);
        });
        Bell::send($this->creator, 'Pesanan pembelian disetujui', "{$this->number} disetujui oleh {$by->name}.", route('admin.purchasing.purchase-orders.show', $this));
    }

    public function sendBack(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            ($this->canDecideBy($by) && filled($note)) || throw new DomainException('Pesanan tidak bisa dikembalikan.');
            $this->update(['status' => 'draft', 'approval_note' => $note]);
        });
        Bell::send($this->creator, 'Pesanan pembelian dikembalikan', "{$this->number}: $note", route('admin.purchasing.purchase-orders.edit', $this));
    }

    /** Hanya sebelum ada barang diterima atau tagihan. */
    public function cancel(): void
    {
        DB::transaction(function () {
            $this->lockFresh();
            (in_array($this->status, ['draft', 'pending_approval', 'approved'], true) && ! $this->lines()->where(fn ($q) => $q->where('qty_received', '>', 0)->orWhere('qty_billed', '>', 0))->exists())
                || throw new DomainException('Pesanan sudah ada penerimaan atau tagihan; tutup saja bila sisanya tidak akan dikirim.');
            $this->update(['status' => 'cancelled']);
        });
    }

    /** Sisa barang tidak akan dikirim pemasok: tutup pesanan. */
    public function close(): void
    {
        $this->status === 'partial' || throw new DomainException('Hanya pesanan yang diterima sebagian yang bisa ditutup.');
        $this->update(['status' => 'closed']);
    }

    public function refreshStatus(): void
    {
        if (! in_array($this->status, ['approved', 'partial', 'received'], true)) {
            return;
        }
        $lines = $this->lines()->get();
        $status = match (true) {
            $lines->every(fn (PurchaseOrderLine $l) => $l->remainingToReceive() <= 0) => 'received',
            $lines->contains(fn (PurchaseOrderLine $l) => $l->qty_received > 0) => 'partial',
            default => 'approved',
        };
        $this->update(['status' => $status]);
    }

    /** Draf penerimaan barang berisi sisa yang belum diterima, dengan harga beli bersih dari pesanan. */
    public function receive(): StockReceipt
    {
        return DB::transaction(function () {
            // Dikunci: klik ganda tidak membuat dua draf penerimaan untuk pesanan yang sama.
            $this->lockFresh();
            in_array($this->status, ['approved', 'partial'], true) || throw new DomainException('Pesanan belum disetujui atau sudah selesai diterima.');
            $this->receipts()->where('status', 'draft')->exists() && throw new DomainException('Masih ada penerimaan barang berstatus draf untuk pesanan ini; posting atau hapus dulu.');

            $receipt = StockReceipt::create([
                'number' => DocumentNumber::next('GR'), 'warehouse_id' => $this->warehouse_id, 'purchase_order_id' => $this->id, 'received_on' => Biz::today(),
                'supplier_name' => $this->supplier->name, 'created_by' => auth()->user()?->id,
            ]);
            foreach ($this->lines as $line) {
                $line->remainingToReceive() > 0 && $receipt->lines()->create(['item_id' => $line->item_id, 'qty' => $line->remainingToReceive(), 'unit_cost' => Fx::base($line->netUnit(), $this->rateValue()), 'purchase_order_line_id' => $line->id]);
            }

            return $receipt;
        });
    }
}
