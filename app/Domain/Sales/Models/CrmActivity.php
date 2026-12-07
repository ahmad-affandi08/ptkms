<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property CarbonInterface $happened_at
 * @property CarbonInterface|null $next_follow_up
 */
class CrmActivity extends Model
{
    use Audited;

    public const TYPES = ['call' => 'Telepon', 'visit' => 'Kunjungan', 'whatsapp' => 'WhatsApp', 'email' => 'Email', 'demo' => 'Demo alat', 'other' => 'Lainnya'];

    protected $guarded = [];

    protected function casts(): array
    {
        return ['happened_at' => 'datetime', 'next_follow_up' => 'date', 'follow_up_done' => 'boolean'];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @param  Builder<CrmActivity>  $query
     * @return Builder<CrmActivity>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->ownerIdsFor('penjualan.lihat-semua');

        return $ids === null ? $query : $query->whereIn('user_id', $ids);
    }

    /**
     * Tindak lanjut yang belum selesai dan jatuh tempo (sampai $days hari ke depan).
     *
     * @param  Builder<CrmActivity>  $query
     * @return Builder<CrmActivity>
     */
    public function scopeDue(Builder $query, int $days = 0): Builder
    {
        return $query->where('follow_up_done', false)->whereDate('next_follow_up', '<=', Biz::today()->addDays($days));
    }
}
