<?php

namespace App\Domain\Sales\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\HasImages;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;

class Customer extends Model implements HasMedia
{
    use Audited;
    use HasImages;

    public const TYPES = ['hospital' => 'Rumah sakit', 'clinic' => 'Klinik', 'puskesmas' => 'Puskesmas', 'lab' => 'Laboratorium', 'distributor' => 'Distributor', 'government' => 'Instansi pemerintah', 'other' => 'Lainnya'];

    public const STATUSES = ['prospect' => 'Prospek', 'active' => 'Aktif', 'inactive' => 'Tidak aktif'];

    protected $guarded = [];

    protected $attributes = ['status' => 'prospect', 'type' => 'hospital', 'payment_terms_days' => 30];

    protected function casts(): array
    {
        return ['credit_limit' => 'float', 'show_on_site' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::saving(function (self $customer) {
            $customer->name_key = self::key($customer->name);
            $customer->province_code && $customer->city ??= Provinces::name($customer->province_code);
        });
        static::creating(function (self $customer) {
            $customer->code = filled($customer->code) ? $customer->code : 'CUST-'.str_pad((string) ((static::max('id') ?? 0) + 1), 4, '0', STR_PAD_LEFT);
        });
    }

    /** Nama tanpa huruf besar, tanda baca, dan awalan umum, supaya "RS. Abdi Waluyo" dan "rs abdi waluyo" dianggap sama. */
    public static function key(string $name): string
    {
        return (string) preg_replace('/^(rumahsakit|rsud|rsu|rs|klinik|pt|cv)/', '', (string) preg_replace('/[^a-z0-9]/', '', Str::lower($name)));
    }

    /** Pelanggan dengan nama yang sama sudah ada (dicek lintas pemilik tanpa membuka datanya). */
    public static function nameTaken(string $name, ?int $ignoreId = null): bool
    {
        return static::where('name_key', self::key($name))->when($ignoreId, fn (Builder $q) => $q->whereKeyNot($ignoreId))->exists();
    }

    /**
     * Logo klien di situs publik (hanya pelanggan yang ditandai tampil).
     *
     * @return array{name: string, url: string|null, logo: array{thumb: string, large: string, alt: string}|null}
     */
    public function toPublic(): array
    {
        return ['name' => $this->name, 'url' => $this->site_url, 'logo' => $this->cover()];
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    /** @return HasMany<Opportunity, $this> */
    public function opportunities(): HasMany
    {
        return $this->hasMany(Opportunity::class);
    }

    /** @return HasMany<CrmActivity, $this> */
    public function activities(): HasMany
    {
        return $this->hasMany(CrmActivity::class)->latest('happened_at');
    }

    /** @return HasMany<Invoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** Piutang yang belum dibayar. */
    public function outstanding(): float
    {
        return (float) $this->invoices()->where('status', 'issued')->selectRaw('COALESCE(SUM(total - paid_total), 0) as due')->value('due');
    }

    /**
     * @param  Builder<Customer>  $query
     * @param  list<int>|null  $ownerIds
     * @return Builder<Customer>
     */
    public function scopeOwnedBy(Builder $query, ?array $ownerIds): Builder
    {
        return $ownerIds === null ? $query : $query->whereIn('owner_id', $ownerIds);
    }

    /**
     * Sales hanya melihat pelanggan miliknya (dan bawahannya bila manajer); yang berhak melihat semua, melihat semuanya.
     *
     * @param  Builder<Customer>  $query
     * @return Builder<Customer>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $query->ownedBy($user->ownerIdsFor('pelanggan.lihat-semua'));
    }

    /** Boleh diubah: pemegang pelanggan.kelola; hanya miliknya sendiri kecuali ia melihat semua pelanggan. */
    public function editableBy(User $user): bool
    {
        return $user->can('pelanggan.kelola') && ($user->can('pelanggan.lihat-semua') || $this->owner_id === $user->id);
    }
}
