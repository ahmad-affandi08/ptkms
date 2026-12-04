<?php

namespace App\Domain\Purchasing\Models;

use App\Filament\Resources\SupplierPaymentResource;
use App\Models\Concerns\Audited;
use App\Domain\Accounting\Support\Ledger;
use App\Support\Bell;
use App\Support\DocumentNumber;
use App\Support\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use App\Models\User;

/**
 * Pembayaran ke pemasok: diajukan satu orang, disetujui orang lain (pemisahan tugas). Satu pembayaran bisa melunasi beberapa tagihan.
 *
 * @property CarbonInterface $paid_on
 * @property float $amount
 * @property string $status
 */
class SupplierPayment extends Model
{
    use Audited;

    public const STATUSES = ['pending' => 'Menunggu persetujuan', 'paid' => 'Dibayar', 'cancelled' => 'Dibatalkan'];

    protected $guarded = [];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return ['paid_on' => 'date', 'approved_at' => 'datetime', 'amount' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $payment) {
            $payment->paid_on ??= today();
            $payment->number = filled($payment->number) ? $payment->number : DocumentNumber::next('PAY', $payment->paid_on);
            $payment->created_by ??= auth()->user()?->id;
        });
    }

    /** @return BelongsTo<Supplier, $this> */
    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<SupplierPaymentAllocation, $this> */
    public function allocations(): HasMany
    {
        return $this->hasMany(SupplierPaymentAllocation::class);
    }

    public function refreshTotal(): void
    {
        $this->forceFill(['amount' => round((float) $this->allocations()->sum('amount'), 2)])->saveQuietly();
    }

    public function canDecideBy(User $user): bool
    {
        return $this->status === 'pending' && $user->can('hutang.setujui') && $this->created_by !== $user->id;
    }

    public function notifyApprovers(): void
    {
        User::permission('hutang.setujui')->where('is_active', true)->whereKeyNot($this->created_by)->get()->each(
            fn (User $user) => Bell::send($user, 'Pembayaran pemasok butuh persetujuan', "{$this->number} ({$this->supplier->name}) ".Money::rp($this->amount).'.', SupplierPaymentResource::getUrl('view', ['record' => $this])),
        );
    }

    /** Menyetujui = membayar: tiap tagihan diperiksa ulang (milik pemasok yang sama, terbuka, jumlah tidak melebihi sisa) dan terbayar. */
    public function approve(User $by): void
    {
        $this->canDecideBy($by) || throw new DomainException('Anda tidak berwenang menyetujui pembayaran ini (pembuat pembayaran tidak boleh menyetujuinya sendiri).');
        $this->allocations()->exists() || throw new DomainException('Pembayaran belum memuat tagihan.');
        $this->refreshTotal();

        DB::transaction(function () use ($by) {
            foreach ($this->allocations()->get() as $allocation) {
                $bill = SupplierBill::lockForUpdate()->findOrFail($allocation->supplier_bill_id);
                $bill->supplier_id === $this->supplier_id || throw new DomainException("Tagihan {$bill->number} bukan milik pemasok ini.");
                $bill->status === 'open' || throw new DomainException("Tagihan {$bill->number} tidak terbuka (status: ".(SupplierBill::STATUSES[$bill->status] ?? $bill->status).').');
                ($allocation->amount > 0 && $allocation->amount - $bill->outstanding() <= 0.005) || throw new DomainException("Jumlah untuk {$bill->number} melebihi sisa tagihan (".Money::rp($bill->outstanding()).').');
                $bill->update(['paid_total' => round($bill->paid_total + $allocation->amount, 2)]);
            }
            $this->update(['status' => 'paid', 'approved_by' => $by->id, 'approved_at' => now()]);
            Ledger::supplierPayment($this);
        });
        Bell::send($this->creator, 'Pembayaran pemasok disetujui', "{$this->number} dibayarkan.", SupplierPaymentResource::getUrl('view', ['record' => $this]));
    }

    public function cancel(User $by, string $reason): void
    {
        ($this->status === 'pending' && filled($reason)) || throw new DomainException('Hanya pengajuan yang belum dibayar yang bisa dibatalkan, dan alasan wajib diisi.');
        ($this->created_by === $by->id || $by->can('hutang.setujui')) || throw new DomainException('Anda tidak berwenang membatalkan pembayaran ini.');
        $this->update(['status' => 'cancelled', 'notes' => trim("{$this->notes} Dibatalkan: $reason")]);
    }
}
