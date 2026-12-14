<?php

namespace App\Domain\Sales\Models;

use App\Domain\Sales\SalesServiceProvider;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasImages;
use App\Models\User;
use App\Support\DocumentNumber;
use App\Support\Provinces;
use Closure;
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
            $customer->code = filled($customer->code) ? $customer->code : DocumentNumber::code($customer, 'code', 'CUST');
        });
    }

    /** Nama tanpa huruf besar, tanda baca, dan awalan umum, supaya "RS. Abdi Waluyo" dan "rs abdi waluyo" dianggap sama. */
    public static function key(string $name): string
    {
        return (string) preg_replace('/^(rumahsakit|rsud|rsu|rs|klinik|pt|cv)/', '', (string) preg_replace('/[^a-z0-9]/', '', Str::lower($name)));
    }

    /** Id pelanggan bila namanya cocok dengan tepat satu pelanggan; kosong atau lebih dari satu → null (tidak menebak). */
    public static function matchingName(string $name): ?int
    {
        $key = self::key($name);
        $ids = $key === '' ? [] : static::where('name_key', $key)->limit(2)->pluck('id')->all();

        return count($ids) === 1 ? (int) $ids[0] : null;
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
        return (float) $this->invoices()->where('status', 'issued')->selectRaw('COALESCE(SUM((total - paid_total) * exchange_rate), 0) as due')->value('due');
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

    /**
     * Pilihan pelanggan untuk menautkan data lain (proyek, testimoni, mitra RS); null bila pengguna tidak punya akses pelanggan.
     *
     * @return array<int, string>|null
     */
    public static function pickerFor(User $user): ?array
    {
        return $user->canAny(SalesServiceProvider::CUSTOMER_ACCESS) ? static::visibleTo($user)->orderBy('name')->pluck('name', 'id')->all() : null;
    }

    /**
     * Aturan validasi `customer_id`: hanya pelanggan yang boleh dilihat pengguna ini yang bisa ditautkan.
     *
     * @return list<mixed>
     */
    public static function linkRules(): array
    {
        return ['nullable', 'integer', function (string $attribute, mixed $value, Closure $fail) {
            $user = auth()->user();
            $user instanceof User && static::pickerFor($user) !== null && static::visibleTo($user)->whereKey($value)->exists() || $fail('Pelanggan tidak ditemukan.');
        }];
    }

    /** Boleh diubah: pemegang pelanggan.kelola; hanya miliknya sendiri kecuali ia melihat semua pelanggan. */
    public function editableBy(User $user): bool
    {
        return $user->can('pelanggan.kelola') && ($user->can('pelanggan.lihat-semua') || $this->owner_id === $user->id);
    }
}
