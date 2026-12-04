<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Sales\Models\Customer;
use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Supplier extends Model
{
    use Audited;

    protected $guarded = [];

    protected $attributes = ['payment_terms_days' => 30, 'is_active' => true];

    protected function casts(): array
    {
        // Rekening bank terenkripsi, sama seperti data sensitif karyawan.
        return ['is_active' => 'boolean', 'bank_account' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $supplier) => $supplier->name_key = Customer::key($supplier->name));
        static::creating(fn (self $supplier) => $supplier->code = filled($supplier->code) ? $supplier->code : 'SUP-'.str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT));
    }

    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return static::where('name_key', Customer::key($name))->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))->exists();
    }

    /** @return HasMany<PurchaseOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(PurchaseOrder::class);
    }

    /** @return HasMany<SupplierBill, $this> */
    public function bills(): HasMany
    {
        return $this->hasMany(SupplierBill::class);
    }

    /** Utang yang belum dibayar. */
    public function outstanding(): float
    {
        return (float) $this->bills()->whereIn('status', ['open', 'hold'])->selectRaw('COALESCE(SUM(total - paid_total), 0) as due')->value('due');
    }
}
