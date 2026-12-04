<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * @property CarbonInterface|null $expected_close
 */
class Opportunity extends Model
{
    use Audited;

    public const STAGES = ['lead' => 'Prospek baru', 'qualified' => 'Dikualifikasi', 'proposal' => 'Penawaran', 'negotiation' => 'Negosiasi', 'won' => 'Menang', 'lost' => 'Kalah'];

    public const SOURCES = ['website' => 'Situs web', 'referral' => 'Rekomendasi', 'tender' => 'Tender / e-Katalog', 'exhibition' => 'Pameran', 'cold_call' => 'Telepon / kunjungan', 'existing' => 'Pelanggan lama', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected $attributes = ['stage' => 'lead', 'amount' => 0];

    protected function casts(): array
    {
        return ['amount' => 'float', 'expected_close' => 'date'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<Quotation, $this> */
    public function quotations(): HasMany
    {
        return $this->hasMany(Quotation::class);
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, ['won', 'lost'], true);
    }

    public function moveTo(string $stage, ?string $lostReason = null): void
    {
        (array_key_exists($stage, self::STAGES) && ($stage !== 'lost' || filled($lostReason))) || throw new LogicException('Tahap atau alasan tidak valid.');

        $this->update(['stage' => $stage, 'lost_reason' => $stage === 'lost' ? $lostReason : null]);
        // Menang berarti calon pelanggan menjadi pelanggan aktif.
        $stage === 'won' && $this->customer->status === 'prospect' && $this->customer->update(['status' => 'active']);
    }

    /**
     * @param  Builder<Opportunity>  $query
     * @return Builder<Opportunity>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->ownerIdsFor('penjualan.lihat-semua');

        return $ids === null ? $query : $query->whereIn('owner_id', $ids);
    }

    /** Boleh diubah: pemegang penjualan.kelola, dan hanya miliknya sendiri kecuali ia melihat semua. */
    public function editableBy(User $user): bool
    {
        return $user->can('penjualan.kelola') && ($user->ownerIdsFor('penjualan.lihat-semua') === null || $this->owner_id === $user->id);
    }
}
