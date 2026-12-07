<?php

namespace App\Domain\Accounting\Models;

use App\Domain\Accounting\Support\Ledger;
use App\Domain\FieldService\Models\ServiceReport;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Biz;
use Database\Factories\FinanceVoucherFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Voucher pembayaran bank. Alur: maker membuat -> mengajukan -> checker menyetujui/menolak -> signer menandatangani.
 * Semua perpindahan status lewat method di sini; layar admin hanya memanggilnya, jadi aturannya ada di satu tempat.
 *
 * @property Carbon|null $voucher_date
 */
#[UseFactory(FinanceVoucherFactory::class)]
class FinanceVoucher extends Model implements HasMedia
{
    use Audited, LocksRow;

    /** @use HasFactory<FinanceVoucherFactory> */
    use HasFactory, InteractsWithMedia;

    public const STATUSES = ['draft' => 'Draft', 'submitted' => 'Diajukan', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'signed' => 'Selesai'];

    public const COMPANY_NAME = 'PT. Kanda Medical Solution Indonesia';

    public const COMPANY_ADDRESS = 'Ruko Natura Cattleya Utama No 0578 Pengasinan, Gunung Sindur kab Bogor - Jawa Barat 16340';

    /** QR/tanda tangan tiap pihak: satu file per slot, disimpan privat. */
    public const QR_COLLECTIONS = ['processed' => 'Diproses oleh (maker)', 'approved' => 'Disetujui oleh (checker)', 'received' => 'Diterima oleh (signer)'];

    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'voucher_date' => 'date',
            'total_amount' => 'decimal:2',
            'submitted_at' => 'datetime', 'reviewed_at' => 'datetime', 'approved_at' => 'datetime',
            'rejected_at' => 'datetime', 'signed_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $voucher) {
            $voucher->maker_id ??= auth()->user()?->id;
            $voucher->voucher_date ?? $voucher->setAttribute('voucher_date', Biz::today());
            if (blank($voucher->voucher_no)) {
                do {
                    $voucher->voucher_no = 'VCH-'.now()->format('Ymd-His').'-'.random_int(100, 999);
                } while (static::where('voucher_no', $voucher->voucher_no)->exists());
            }
        });
    }

    public function registerMediaCollections(): void
    {
        foreach (array_keys(self::QR_COLLECTIONS) as $collection) {
            $this->addMediaCollection($collection)->useDisk(ServiceReport::MEDIA_DISK)->singleFile();
        }
    }

    /**
     * Pembuat murni hanya melihat voucher buatannya; pemeriksa, penandatangan, dan pemegang izin lihat-semua melihat semuanya.
     *
     * @param  Builder<FinanceVoucher>  $query
     * @return Builder<FinanceVoucher>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return $user->seesAllVouchers() ? $query : $query->where('maker_id', $user->id);
    }

    /** @return BelongsTo<User, $this> */
    public function maker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'maker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function checker(): BelongsTo
    {
        return $this->belongsTo(User::class, 'checker_id');
    }

    /** @return BelongsTo<User, $this> */
    public function signer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'signer_id');
    }

    /** @return HasMany<FinanceVoucherItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(FinanceVoucherItem::class);
    }

    /** @return HasMany<FinanceVoucherLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(FinanceVoucherLog::class)->latest('id');
    }

    /** Total selalu dihitung dari baris item (dipanggil otomatis saat item disimpan/dihapus), supaya tidak bisa berbeda dari rinciannya. */
    public function refreshTotal(): void
    {
        $this->update(['total_amount' => $this->items()->sum('amount')]);
    }

    // --- Siapa boleh melakukan apa -------------------------------------------------------------------------------

    private function isMaker(User $user): bool
    {
        return $user->can('voucher.buat') && $this->maker_id === $user->id;
    }

    /** Maker boleh mengubah vouchernya sendiri selama masih draft atau dikembalikan (ditolak). */
    public function canEditBy(User $user): bool
    {
        return $this->isMaker($user) && in_array($this->status, ['draft', 'rejected'], true);
    }

    public function canSubmitBy(User $user): bool
    {
        return $this->canEditBy($user) && $this->items()->exists();
    }

    public function canReviewBy(User $user): bool
    {
        // Pemisahan tugas: pembuat tidak boleh memeriksa vouchernya sendiri, walau memegang kedua izin.
        return $user->can('voucher.periksa') && $this->maker_id !== $user->id && $this->status === 'submitted';
    }

    public function canSignBy(User $user): bool
    {
        // Pemisahan tugas: penandatangan bukan pembuat dan bukan pemeriksa voucher ini.
        return $user->can('voucher.tandatangan') && ! in_array($user->id, [$this->maker_id, $this->checker_id], true) && $this->status === 'approved';
    }

    // --- Perpindahan status --------------------------------------------------------------------------------------

    public function submit(User $by): void
    {
        DB::transaction(function () use ($by) {
            // Setiap perpindahan status dicek ulang setelah baris dikunci: dua pemeriksa tidak bisa menyetujui dan menolak bersamaan.
            $this->lockFresh();
            $this->allow($this->canSubmitBy($by));
            $this->move('submit', 'submitted', $by, ['submitted_at' => now(), 'rejected_at' => null]);
        });
    }

    public function approve(User $by, ?UploadedFile $qr = null): void
    {
        DB::transaction(function () use ($by, $qr) {
            $this->lockFresh();
            $this->allow($this->canReviewBy($by));
            $qr && $this->addMedia($qr)->toMediaCollection('approved');
            $this->move('approve', 'approved', $by, ['checker_id' => $by->id, 'reviewed_at' => now(), 'approved_at' => now()]);
        });
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->allow($this->canReviewBy($by) && filled($note));
            $this->move('reject', 'rejected', $by, ['checker_id' => $by->id, 'reviewed_at' => now(), 'rejected_at' => now()], $note);
        });
    }

    public function sign(User $by, UploadedFile $qr): void
    {
        DB::transaction(function () use ($by, $qr) {
            $this->lockFresh();
            $this->allow($this->canSignBy($by));
            $this->addMedia($qr)->toMediaCollection('received');
            $this->move('sign', 'signed', $by, ['signer_id' => $by->id, 'signed_at' => now()]);
            Ledger::voucher($this->refresh());
        });
    }

    private function allow(bool $allowed): void
    {
        // Tombol sudah disembunyikan lewat can*By(); ini pengaman bila method dipanggil langsung atau terjadi balapan.
        $allowed || throw new DomainException('Aksi tidak diizinkan untuk status/peran ini.');
    }

    /** @param array<string, mixed> $attributes */
    private function move(string $action, string $to, User $by, array $attributes, ?string $note = null): void
    {
        DB::transaction(function () use ($action, $to, $by, $attributes, $note) {
            $from = $this->status;
            $this->update([...$attributes, 'status' => $to]);
            $this->logs()->create(['user_id' => $by->id, 'action' => $action, 'from_status' => $from, 'to_status' => $to, 'note' => $note]);
        });
    }
}
