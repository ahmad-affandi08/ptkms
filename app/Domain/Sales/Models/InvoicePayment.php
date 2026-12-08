<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $paid_on
 * @property float $amount
 * @property string $number
 */
class InvoicePayment extends Model
{
    use Audited;

    public const METHODS = ['transfer' => 'Transfer bank', 'cash' => 'Tunai', 'giro' => 'Giro / cek', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'amount' => 'float', 'exchange_rate' => 'float'];
    }

    /** @return BelongsTo<Invoice, $this> */
    public function invoice(): BelongsTo
    {
        return $this->belongsTo(Invoice::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Nomor kwitansi, diturunkan dari data (tanpa kolom): KW/{tahun bayar}/{id 5 digit}. */
    public function getNumberAttribute(): string
    {
        return sprintf('KW/%s/%05d', $this->paid_on->format('Y'), $this->id);
    }

    /** Sisa tagihan faktur setelah pembayaran ini (pembayaran sebelumnya menurut tanggal lalu urutan input ikut dihitung). */
    public function balanceAfter(): float
    {
        $paid = (float) $this->invoice->payments()->getQuery()->reorder()
            ->where(fn ($q) => $q->where('paid_on', '<', $this->paid_on)->orWhere(fn ($q) => $q->where('paid_on', $this->paid_on)->where('id', '<=', $this->id)))
            ->sum('amount');

        return max(0.0, round($this->invoice->total - $paid, 2));
    }

    /**
     * Mengikuti faktur induknya: pembayaran di luar jangkauan faktur ikut tak terlihat.
     *
     * @param  Builder<InvoicePayment>  $query
     * @return Builder<InvoicePayment>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->whereHas('invoice', fn ($i) => $i->visibleTo($user));
    }
}
