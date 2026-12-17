<?php

namespace App\Domain\Sales\Models;

use App\Domain\Sales\Support\SalesSettings;
use App\Models\Concerns\Audited;
use App\Models\Concerns\HasCurrency;
use App\Models\Concerns\LocksRow;
use App\Models\Concerns\PricedDocument;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use App\Support\DocumentNumber;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * @property CarbonInterface $quote_date
 * @property CarbonInterface $valid_until
 * @property CarbonInterface|null $approved_at
 * @property float $subtotal
 * @property float $discount_total
 * @property float $tax_total
 * @property float $total
 * @property string $currency
 * @property float $exchange_rate
 */
class Quotation extends Model
{
    use Audited, HasCurrency, LocksRow, PricedDocument;

    public const STATUSES = [
        'draft' => 'Draf', 'pending_approval' => 'Menunggu persetujuan', 'approved' => 'Disetujui', 'sent' => 'Terkirim',
        'accepted' => 'Diterima pelanggan', 'rejected' => 'Ditolak pelanggan', 'expired' => 'Kedaluwarsa', 'cancelled' => 'Dibatalkan',
    ];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft', 'approval_level' => 'none'];

    protected function casts(): array
    {
        return ['quote_date' => 'date', 'valid_until' => 'date', 'approved_at' => 'datetime', 'subtotal' => 'float', 'discount_total' => 'float', 'tax_total' => 'float', 'total' => 'float', 'exchange_rate' => 'float'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $quote) {
            $quote->quote_date ??= Biz::today();
            $quote->valid_until ??= $quote->quote_date->copy()->addDays((int) SalesSettings::get('quote_valid_days'));
            $quote->number = filled($quote->number) ? $quote->number : DocumentNumber::next('QT', $quote->quote_date);
            $quote->owner_id ??= auth()->user()?->id;
            $quote->terms ??= SalesSettings::get('terms');
        });
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    /** @return BelongsTo<CustomerContact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(CustomerContact::class, 'contact_id');
    }

    /** @return BelongsTo<Opportunity, $this> */
    public function opportunity(): BelongsTo
    {
        return $this->belongsTo(Opportunity::class);
    }

    /** @return BelongsTo<User, $this> */
    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    /** @return HasMany<QuotationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(QuotationLine::class)->orderBy('sort')->orderBy('id');
    }

    public function isEditable(): bool
    {
        return $this->status === 'draft';
    }

    public function maxDiscount(): float
    {
        return (float) $this->lines()->max('discount_pct');
    }

    /** Ada baris yang dijual di bawah harga pokok setelah diskon. */
    public function belowCost(): bool
    {
        // Harga pokok dalam rupiah; harga penawaran valuta asing dikonversi dengan kursnya.
        return $this->lines()->where('cost', '>', 0)->whereRaw('unit_price * ? * (1 - discount_pct / 100) < cost', [$this->rateValue()])->exists();
    }

    /** none = bebas; manager = melewati batas sales; director = melewati batas manajer atau di bawah harga pokok. */
    public function requiredLevel(): string
    {
        return self::levelFor($this->maxDiscount(), $this->belowCost());
    }

    public static function levelFor(float $maxDiscount, bool $belowCost): string
    {
        return match (true) {
            $belowCost || $maxDiscount > (float) SalesSettings::get('discount_manager_max') => 'director',
            $maxDiscount > (float) SalesSettings::get('discount_sales_max') => 'manager',
            default => 'none',
        };
    }

    /** Pembuat hanya boleh menyetujui sendiri bila tidak ada yang perlu disetujui, atau ia memegang diskon bebas; manajer harus disetujui orang lain. */
    public static function selfApprovable(User $user, string $level): bool
    {
        return $level === 'none' || $user->can('penjualan.diskon-bebas');
    }

    public static function canApproveLevel(User $user, string $level): bool
    {
        return match ($level) {
            'none' => true,
            'manager' => $user->canAny(['penjualan.setujui-diskon', 'penjualan.diskon-bebas']),
            default => $user->can('penjualan.diskon-bebas'),
        };
    }

    /** Memeriksa batas diskon; yang bebas diskon menyetujui sendiri, selainnya (termasuk manajer atas penawarannya) menunggu orang lain. */
    public function submit(User $by): void
    {
        ($this->status === 'draft' && $this->lines()->exists()) || throw new DomainException('Penawaran harus berstatus draf dan punya minimal satu baris.');
        $this->lines()->where('qty', '<=', 0)->exists() && throw new DomainException('Jumlah tiap baris harus lebih dari nol.');

        $level = $this->requiredLevel();
        $ok = self::selfApprovable($by, $level);
        $this->update([
            'approval_level' => $level, 'status' => $ok ? 'approved' : 'pending_approval',
            'approved_by' => $ok && $level !== 'none' ? $by->id : null, 'approved_at' => $ok && $level !== 'none' ? now() : null, 'approval_note' => null,
        ]);

        ! $ok && $this->tellApprovers();
    }

    public function canDecideBy(User $user): bool
    {
        return $this->status === 'pending_approval' && self::canApproveLevel($user, $this->approval_level) && $this->owner_id !== $user->id;
    }

    public function approve(User $by, ?string $note = null): void
    {
        $this->owner_id === $by->id && throw new DomainException('Penawaran buatan sendiri harus disetujui orang lain.');
        $this->canDecideBy($by) || throw new DomainException('Anda tidak berwenang menyetujui penawaran ini.');
        $this->update(['status' => 'approved', 'approved_by' => $by->id, 'approved_at' => now(), 'approval_note' => $note]);
        Bell::send($this->owner, 'Penawaran disetujui', "{$this->number} disetujui oleh {$by->name}.", route('admin.sales.quotations.show', $this));
    }

    public function sendBack(User $by, string $note): void
    {
        ($this->canDecideBy($by) && filled($note)) || throw new DomainException('Penawaran tidak bisa dikembalikan.');
        $this->update(['status' => 'draft', 'approval_note' => $note]);
        Bell::send($this->owner, 'Penawaran dikembalikan', "{$this->number}: $note", route('admin.sales.quotations.edit', $this));
    }

    private function tellApprovers(): void
    {
        $permissions = $this->approval_level === 'director' ? ['penjualan.diskon-bebas'] : ['penjualan.setujui-diskon', 'penjualan.diskon-bebas'];
        User::permission($permissions)->where('is_active', true)->whereKeyNot($this->owner_id)->get()->each(
            fn (User $user) => Bell::send($user, 'Penawaran butuh persetujuan', "{$this->number} ({$this->customer->name}), diskon sampai {$this->maxDiscount()}%.", route('admin.sales.quotations.show', $this)),
        );
    }

    public function markSent(): void
    {
        $this->status === 'approved' || throw new DomainException('Hanya penawaran yang sudah disetujui yang bisa dikirim.');
        $this->update(['status' => 'sent']);
        $this->opportunity?->isOpen() && ! in_array($this->opportunity->stage, ['proposal', 'negotiation'], true) && $this->opportunity->moveTo('proposal');
    }

    public function accept(): void
    {
        in_array($this->status, ['approved', 'sent'], true) || throw new DomainException('Penawaran belum disetujui atau dikirim.');
        $this->valid_until->lt(Biz::today()) && throw new DomainException('Penawaran sudah kedaluwarsa; buat penawaran baru.');
        $this->update(['status' => 'accepted']);
        $this->opportunity?->isOpen() && $this->opportunity->moveTo('won');
    }

    public function decline(?string $reason = null): void
    {
        in_array($this->status, ['approved', 'sent'], true) || throw new DomainException('Penawaran belum dikirim.');
        $this->update(['status' => 'rejected', 'approval_note' => $reason ?? $this->approval_note]);
    }

    public function cancel(): void
    {
        in_array($this->status, ['draft', 'pending_approval', 'approved', 'sent'], true) || throw new DomainException('Penawaran tidak bisa dibatalkan.');
        $this->update(['status' => 'cancelled']);
    }

    /** Penawaran terkirim yang lewat masa berlakunya menjadi kedaluwarsa (dijalankan harian). */
    public static function expireOverdue(): int
    {
        return static::whereIn('status', ['approved', 'sent'])->whereDate('valid_until', '<', Biz::today())->update(['status' => 'expired']);
    }

    /** Salinan sebagai draf baru (revisi atau penawaran serupa). */
    public function duplicate(User $by): self
    {
        return DB::transaction(function () use ($by) {
            $copy = static::create(['customer_id' => $this->customer_id, 'contact_id' => $this->contact_id, 'opportunity_id' => $this->opportunity_id, 'owner_id' => $by->id, 'subject' => $this->subject, 'notes' => $this->notes, 'terms' => $this->terms]);
            foreach ($this->lines as $line) {
                $copy->lines()->create($line->only(['item_id', 'description', 'qty', 'unit', 'unit_price', 'discount_pct', 'tax_rate', 'cost', 'sort']));
            }

            return $copy->refresh();
        });
    }

    /** Pesanan penjualan dari penawaran yang diterima pelanggan. */
    public function toOrder(User $by, ?string $poNo = null, ?CarbonInterface $poDate = null): SalesOrder
    {
        return DB::transaction(function () use ($poNo, $poDate) {
            // Dikunci: klik ganda tidak membuat dua pesanan dari satu penawaran.
            $this->lockFresh();
            $this->status === 'accepted' || throw new DomainException('Penawaran belum diterima pelanggan.');
            $this->orders()->where('status', '!=', 'cancelled')->exists() && throw new DomainException('Penawaran ini sudah dibuatkan pesanan.');

            $order = SalesOrder::create([
                'quotation_id' => $this->id, 'customer_id' => $this->customer_id, 'owner_id' => $this->owner_id, 'customer_po_no' => $poNo, 'customer_po_date' => $poDate,
                'delivery_address' => $this->customer->address, 'notes' => $this->notes, 'currency' => $this->currency, 'exchange_rate' => $this->exchange_rate,
            ]);
            foreach ($this->lines as $line) {
                $order->lines()->create($line->only(['item_id', 'description', 'qty', 'unit', 'unit_price', 'discount_pct', 'tax_rate', 'sort']));
            }

            return $order->refresh();
        });
    }

    /** @return HasMany<SalesOrder, $this> */
    public function orders(): HasMany
    {
        return $this->hasMany(SalesOrder::class);
    }

    /**
     * Sales melihat penawarannya; pemberi persetujuan juga melihat yang menunggu keputusannya, siapa pun pemiliknya.
     *
     * @param  Builder<Quotation>  $query
     * @return Builder<Quotation>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->ownerIdsFor('penjualan.lihat-semua');
        $approver = $user->canAny(['penjualan.setujui-diskon', 'penjualan.diskon-bebas']);

        return $query->when($ids !== null, fn (Builder $q) => $q->where(fn ($w) => $w->whereIn('owner_id', $ids)->when($approver, fn ($w) => $w->orWhere('status', 'pending_approval'))));
    }

    /** Pemilik (atau yang melihat semua) dengan izin penjualan.kelola. */
    public function manageableBy(User $user): bool
    {
        return $user->can('penjualan.kelola') && ($this->owner_id === $user->id || $user->can('penjualan.lihat-semua'));
    }

    /** Hanya draf, hanya pemiliknya. Setelah diajukan, ubah lewat salinan baru. */
    public function editableBy(User $user): bool
    {
        return $this->status === 'draft' && $this->manageableBy($user);
    }
}
