<?php

namespace App\Domain\FieldService\Models;

use App\Domain\FieldService\Notifications\ReportAssigned;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LinksCustomer;
use App\Models\User;
use App\Support\Bell;
use Database\Factories\ServiceReportFactory;
use DomainException;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;
use Throwable;

/**
 * @property array<string, mixed>|null $details
 * @property int|null $customer_id
 * @property Carbon $opened_at
 * @property Carbon|null $completed_at
 */
#[UseFactory(ServiceReportFactory::class)]
class ServiceReport extends Model implements HasMedia
{
    use Audited;

    /** @use HasFactory<ServiceReportFactory> */
    use HasFactory, InteractsWithMedia;

    use LinksCustomer;

    public const CUSTOMER_NAME_FIELD = 'customer_name';

    public const STATUSES = ['open' => 'Baru', 'progress' => 'Dikerjakan', 'done' => 'Selesai'];

    public const JOB_TYPES = [
        'inspection' => 'Inspection',
        'ppm' => 'PPM/Maintenance',
        'repair' => 'Repair',
        'sales_support' => 'Sales Support',
        'test_comm' => 'Test & Comm.',
        'training' => 'Training',
        'installation' => 'Installation',
        'others' => 'Others',
    ];

    /** Foto dan lampiran servis adalah data pelanggan, jadi disimpan di disk privat (bukan `public`). */
    public const MEDIA_DISK = 'local';

    protected $guarded = [];

    protected $attributes = ['status' => 'open'];

    protected function casts(): array
    {
        return ['details' => 'array', 'opened_at' => 'datetime', 'completed_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::creating(function (self $report) {
            $report->opened_at ?? $report->setAttribute('opened_at', now());
            $report->created_by ??= auth()->user()?->id;
            if (blank($report->dispatch_no)) {
                do {
                    $report->dispatch_no = now()->format('Ymd-His').'-'.random_int(100, 999);
                } while (static::where('dispatch_no', $report->dispatch_no)->exists());
            }
        });
    }

    public function registerMediaCollections(): void
    {
        foreach (['before', 'after', 'problem', 'attachments'] as $collection) {
            $this->addMediaCollection($collection)->useDisk(self::MEDIA_DISK);
        }
    }

    /**
     * Pembatasan baris: pengelola servis melihat semua; teknisi hanya laporan yang ditugaskan kepadanya; selain itu tidak ada.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        return match (true) {
            $user->canManageService() => $query,
            $user->can('servis.kerjakan') => $query->where('technician_id', $user->id),
            default => $query->whereRaw('1 = 0'),
        };
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function technician(): BelongsTo
    {
        return $this->belongsTo(User::class, 'technician_id');
    }

    /** @return HasMany<ServiceReportLog, $this> */
    public function logs(): HasMany
    {
        return $this->hasMany(ServiceReportLog::class)->latest('id');
    }

    public function moveTo(string $status, ?User $by = null, ?string $note = null): void
    {
        DB::transaction(function () use ($status, $by, $note) {
            $from = $this->status;
            $this->update(['status' => $status, 'completed_at' => $status === 'done' ? now() : null]);
            $this->log($from, $status, $by, $note);
        });

        if ($status === 'done' && $this->creator && ! $this->creator->is($by)) {
            $this->tell($this->creator, 'Laporan selesai', "{$this->dispatch_no} ({$this->customer_name}) diselesaikan oleh ".($by instanceof User ? $by->name : 'teknisi').'.');
        }
    }

    /** Syarat Selesai yang sama di web dan mobile: nama dan tanda tangan pelanggan sudah tersimpan di laporan. */
    public function ensureSigned(): void
    {
        $d = $this->details ?? [];
        filled($d['approved_signature'] ?? null) && filled($d['approved_by'] ?? null)
            || throw new DomainException('Tanda tangan dan nama pelanggan wajib diisi sebelum laporan diselesaikan.');
    }

    /** Membuka kembali laporan Selesai; hanya admin/admin servis dan wajib ada alasan. */
    public function reopen(User $by, string $note): void
    {
        $this->status === 'done' && $by->canManageService() && filled($note) || throw new DomainException('Laporan tidak bisa dibuka kembali.');

        $this->moveTo('progress', $by, "Dibuka kembali: {$note}");
        $this->tell($this->technician, 'Laporan dibuka kembali', "{$this->dispatch_no} dibuka kembali oleh {$by->name}: {$note}");
    }

    public function assignTo(User $technician, ?User $by = null): void
    {
        DB::transaction(function () use ($technician, $by) {
            $details = $this->details ?? [];
            $this->update([
                'technician_id' => $technician->id,
                'details' => blank($details['fse_name'] ?? null) ? [...$details, 'fse_name' => $technician->name] : $details,
            ]);
            $note = "Ditugaskan ke {$technician->name}";
            $this->status === 'open' ? $this->moveTo('progress', $by, $note) : $this->log($this->status, $this->status, $by, $note);
        });

        $this->tell($technician, 'Penugasan baru', "{$this->dispatch_no} - {$this->customer_name} ditugaskan kepada Anda.");

        // Email gagal tidak boleh membatalkan penugasan yang sudah tersimpan.
        try {
            $technician->notify(new ReportAssigned($this));
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function tell(?User $user, string $title, string $body): void
    {
        Bell::send($user, $title, $body, route('admin.field-service.service-reports.show', $this->id), 'Buka laporan');
    }

    private function log(?string $from, string $to, ?User $by, ?string $note): void
    {
        $this->logs()->create(['user_id' => $by?->id, 'from_status' => $from, 'to_status' => $to, 'note' => $note]);
    }
}
