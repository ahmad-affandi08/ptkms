<?php

namespace App\Domain\Sales\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Models\Concerns\Audited;
use App\Models\Concerns\PricedDocument;
use App\Models\User;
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
 * @property CarbonInterface $invoice_date
 * @property CarbonInterface $due_date
 * @property float $subtotal
 * @property float $discount_total
 * @property float $tax_total
 * @property float $total
 * @property float $paid_total
 * @property string $status
 */
class Invoice extends Model
{
    use Audited, PricedDocument;

    public const STATUSES = ['issued' => 'Terbit', 'void' => 'Dibatalkan'];

    protected $guarded = [];

    protected $attributes = ['status' => 'issued'];

    protected function casts(): array
    {
        return ['invoice_date' => 'date', 'due_date' => 'date', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'paid_total' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $invoice) {
            $invoice->invoice_date ??= today();
            $invoice->number = filled($invoice->number) ? $invoice->number : DocumentNumber::next('INV', $invoice->invoice_date);
            $invoice->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    /** @return BelongsTo<DeliveryOrder, $this> */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(DeliveryOrder::class, 'delivery_order_id');
    }

    /** @return HasMany<InvoiceLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(InvoiceLine::class);
    }

    /** @return HasMany<InvoicePayment, $this> */
    public function payments(): HasMany
    {
        return $this->hasMany(InvoicePayment::class)->orderBy('paid_on');
    }

    public function outstanding(): float
    {
        return $this->status === 'void' ? 0.0 : round($this->total - $this->paid_total, 2);
    }

    /** unpaid | partial | paid | overdue | void */
    public function paymentStatus(): string
    {
        return match (true) {
            $this->status === 'void' => 'void',
            $this->outstanding() <= 0 => 'paid',
            $this->due_date->lt(today()) => 'overdue',
            $this->paid_total > 0 => 'partial',
            default => 'unpaid',
        };
    }

    /**
     * Faktur atas barang yang sudah dikirim tetapi belum ditagih pada surat jalan itu.
     * Harga, diskon, dan pajak mengikuti pesanan; jatuh tempo mengikuti termin pelanggan.
     */
    public static function fromDelivery(DeliveryOrder $delivery, User $by): self
    {
        $delivery->status === 'shipped' || throw new DomainException('Surat jalan belum dikirim.');
        $order = $delivery->order;

        return DB::transaction(function () use ($delivery, $order, $by) {
            $lines = [];
            foreach ($delivery->lines()->with('orderLine')->get() as $line) {
                $orderLine = SalesOrderLine::lockForUpdate()->findOrFail($line->sales_order_line_id);
                $qty = min((float) $line->qty, $orderLine->remainingToInvoice());
                if ($qty > 0) {
                    $lines[] = [$orderLine, $qty];
                }
            }
            $lines || throw new DomainException('Semua barang pada surat jalan ini sudah difakturkan.');

            $invoice = static::create([
                'sales_order_id' => $order->id, 'delivery_order_id' => $delivery->id, 'customer_id' => $order->customer_id, 'invoice_date' => today(),
                'due_date' => today()->addDays($order->customer->payment_terms_days), 'created_by' => $by->id,
            ]);
            foreach ($lines as [$orderLine, $qty]) {
                $invoice->lines()->create([
                    'sales_order_line_id' => $orderLine->id, 'description' => $orderLine->description, 'qty' => $qty, 'unit' => $orderLine->unit,
                    'unit_price' => $orderLine->unit_price, 'discount_pct' => $orderLine->discount_pct, 'tax_rate' => $orderLine->tax_rate,
                ]);
                $orderLine->update(['qty_invoiced' => $orderLine->qty_invoiced + $qty]);
            }
            $order->refreshStatus();
            $invoice->refresh();
            Ledger::invoice($invoice);

            return $invoice;
        });
    }

    public function recordPayment(float $amount, CarbonInterface $paidOn, string $method, ?string $reference, User $by, ?int $accountId = null): InvoicePayment
    {
        return DB::transaction(function () use ($amount, $paidOn, $method, $reference, $by, $accountId) {
            // Cek setelah baris dikunci: dua pembayaran bersamaan tidak boleh sama-sama lolos dari sisa tagihan yang sama.
            $this->lockFresh();
            $this->status === 'issued' || throw new DomainException('Faktur dibatalkan.');
            ($amount > 0 && $amount - $this->outstanding() <= 0.005) || throw new DomainException('Jumlah harus lebih dari nol dan tidak melebihi sisa tagihan ('.Money::rp($this->outstanding()).').');

            $payment = $this->payments()->create(['paid_on' => $paidOn, 'amount' => $amount, 'method' => $method, 'reference' => $reference, 'account_id' => $accountId, 'created_by' => $by->id]);
            $this->update(['paid_total' => round((float) $this->payments()->sum('amount'), 2)]);
            Ledger::invoicePayment($payment);

            return $payment;
        });
    }

    /** Baca ulang atribut baris ini dengan kunci tulis (hanya di dalam transaksi), supaya keputusan memakai data terbaru. */
    private function lockFresh(): void
    {
        $this->setRawAttributes(static::lockForUpdate()->findOrFail($this->id)->getAttributes(), true);
    }

    /** Faktur yang sudah ada pembayarannya tidak bisa dibatalkan; hapus pembayarannya dulu lewat Keuangan. */
    public function void(string $reason): void
    {
        filled($reason) || throw new DomainException('Alasan wajib diisi.');

        DB::transaction(function () use ($reason) {
            $this->lockFresh();
            ($this->status === 'issued' && $this->paid_total <= 0) || throw new DomainException('Faktur sudah ada pembayaran atau sudah dibatalkan.');

            foreach ($this->lines as $line) {
                $line->sales_order_line_id && SalesOrderLine::whereKey($line->sales_order_line_id)->decrement('qty_invoiced', $line->qty);
            }
            $this->update(['status' => 'void', 'void_reason' => $reason]);
            Ledger::invoiceVoid($this);
            $this->order?->refreshStatus();
        });
    }

    /**
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'issued')->whereColumn('paid_total', '<', 'total');
    }

    /**
     * Sales melihat faktur pesanannya (untuk menagih); keuangan melihat semuanya.
     *
     * @param  Builder<Invoice>  $query
     * @return Builder<Invoice>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->can('faktur.kelola') ? null : $user->ownerIdsFor('penjualan.lihat-semua');

        return $ids === null ? $query : $query->whereHas('order', fn ($o) => $o->whereIn('owner_id', $ids));
    }
}
