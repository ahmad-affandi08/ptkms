<?php

namespace App\Domain\Accounting\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property string $code
 * @property string $name
 * @property string $type
 * @property bool|null $lines_exists terisi bila dimuat dengan withExists('lines')
 */
class Account extends Model
{
    use Audited;

    public const TYPES = ['asset' => 'Aset', 'liability' => 'Kewajiban', 'equity' => 'Ekuitas', 'revenue' => 'Pendapatan', 'cogs' => 'Harga pokok', 'expense' => 'Beban'];

    protected $guarded = [];

    protected $attributes = ['is_bank' => false, 'is_active' => true];

    protected function casts(): array
    {
        return ['is_bank' => 'boolean', 'is_active' => 'boolean'];
    }

    /** @return HasMany<JournalLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }

    /** Aset, harga pokok, dan beban bersaldo normal debit; sisanya kredit. */
    public function isDebitNormal(): bool
    {
        return in_array($this->type, ['asset', 'cogs', 'expense'], true);
    }

    public function label(): string
    {
        return "{$this->code} · {$this->name}";
    }

    /**
     * @param  Builder<Account>  $query
     * @return Builder<Account>
     */
    public function scopeUsable(Builder $query): Builder
    {
        return $query->where('is_active', true)->orderBy('code');
    }
}
