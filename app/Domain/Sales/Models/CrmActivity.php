<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use App\Models\User;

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
}
