<?php

namespace App\Domain\Purchasing\Models;

use App\Domain\Sales\Models\Customer;
use App\Models\Concerns\Audited;
use App\Support\DocumentNumber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Spatie\Activitylog\LogOptions;

class Supplier extends Model
{
    use Audited { getActivitylogOptions as private auditedOptions; }

    protected $guarded = [];

    protected $attributes = ['payment_terms_days' => 30, 'is_active' => true];

    /** Rekening bank terenkripsi di database, jadi tidak boleh masuk log audit sebagai teks biasa. */
    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditedOptions()->logExcept(['bank_account', 'updated_at', 'password']);
    }

    protected function casts(): array
    {
        // Rekening bank terenkripsi, sama seperti data sensitif karyawan.
        return ['is_active' => 'boolean', 'bank_account' => 'encrypted'];
    }

    protected static function booted(): void
    {
        static::saving(fn (self $supplier) => $supplier->name_key = Customer::key($supplier->name));
        static::creating(fn (self $supplier) => $supplier->code = filled($supplier->code) ? $supplier->code : DocumentNumber::code($supplier, 'code', 'SUP'));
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
        return (float) $this->bills()->whereIn('status', ['open', 'hold'])->selectRaw('COALESCE(SUM((total - paid_total) * exchange_rate), 0) as due')->value('due');
    }
}
