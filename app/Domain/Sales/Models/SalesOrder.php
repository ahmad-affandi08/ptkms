<?php

namespace App\Domain\Sales\Models;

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

/**
 * @property CarbonInterface $order_date
 * @property CarbonInterface|null $customer_po_date
 * @property float $subtotal
 * @property float $discount_total
 * @property float $tax_total
 * @property float $total
 * @property string $currency
 * @property float $exchange_rate
 */
class SalesOrder extends Model
{
    use Audited, HasCurrency, PricedDocument;

    public const STATUSES = ['confirmed' => 'Dikonfirmasi', 'partial' => 'Terkirim sebagian', 'delivered' => 'Terkirim semua', 'closed' => 'Selesai', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected $attributes = ['status' => 'confirmed'];

    protected function casts(): array
    {
        return ['order_date' => 'date', 'customer_po_date' => 'date', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'exchange_rate' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $order) {
            $order->order_date ??= Biz::today();
            $order->number = filled($order->number) ? $order->number : DocumentNumber::next('SO', $order->order_date);
            $order->owner_id ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Quotation, $this> */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<SalesOrderLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(SalesOrderLine::class)->orderBy('sort')->orderBy('id');
    }

    /** @return HasMany<DeliveryOrder, $this> */
    public function deliveries(): HasMany
    {
        return $this->hasMany(DeliveryOrder::class);
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Pesanan melewati batas kredit pelanggan (piutang berjalan + pesanan ini, dalam rupiah)? Mengembalikan pesannya. */
    public static function creditProblem(Customer $customer, float $orderTotal): ?string
    {
        if ($customer->credit_limit === null) {
            return null;
        }
        $after = $customer->outstanding() + $orderTotal;

        return $after > $customer->credit_limit
            ? 'Batas kredit '.Money::rp($customer->credit_limit).' terlampaui (piutang + pesanan ini '.Money::rp($after).').'
            : null;
    }

    /** Status mengikuti pengiriman dan faktur. */
    public function refreshStatus(): void
    {
        if ($this->status === 'cancelled') {
            return;
        }
        $lines = $this->lines()->get();
        $delivered = $lines->sum('qty_delivered');
        $status = match (true) {
            $delivered <= 0 => 'confirmed',
            $lines->contains(fn (SalesOrderLine $l) => $l->qty_delivered + 0.0001 < $l->qty) => 'partial',
            $lines->every(fn (SalesOrderLine $l) => $l->qty_invoiced + 0.0001 >= $l->qty) => 'closed',
            default => 'delivered',
        };
        $status !== $this->status && $this->update(['status' => $status]);
    }

    public function cancel(): void
    {
        ($this->status === 'confirmed' && ! $this->deliveries()->exists()) || throw new DomainException('Pesanan yang sudah dikirim tidak bisa dibatalkan.');
        $this->update(['status' => 'cancelled']);
    }

    /**
     * Sales melihat pesanan miliknya; gudang dan keuangan melihat semuanya karena mereka mengirim dan menagih.
     *
     * @param  Builder<SalesOrder>  $query
     * @return Builder<SalesOrder>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->canAny(['pengiriman.kelola', 'faktur.kelola']) ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return $ids === null ? $query : $query->whereIn('owner_id', $ids);
    }
}
