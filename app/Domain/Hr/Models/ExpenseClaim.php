<?php

namespace App\Domain\Hr\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Bell;
use App\Support\Biz;
use App\Support\DocumentNumber;
use App\Support\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Klaim biaya karyawan di luar perjalanan dinas. Alur: diajukan dengan foto bukti → atasan (atau SDM) menyetujui → Keuangan membuat voucher
 * pembayaran (jurnal terbentuk saat voucher ditandatangani, seperti uang muka dinas). Nilai dari klien tidak dipercaya: batas dan akun dihitung di sini.
 *
 * @property CarbonInterface $spent_on
 * @property CarbonInterface|null $decided_at
 */
class ExpenseClaim extends Model implements HasMedia
{
    use Audited, InteractsWithMedia, LocksRow;

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    /** Jenis → [label, kode akun beban]. */
    public const CATEGORIES = [
        'transport' => ['Transportasi, BBM, parkir, tol', '6300'],
        'meal' => ['Makan dan jamuan', '6500'],
        'communication' => ['Pulsa dan internet', '6200'],
        'supplies' => ['Perlengkapan dan bahan kerja', '6500'],
        'other' => ['Lain-lain', '6500'],
    ];

    public const MAX_AMOUNT = 50_000_000;

    /** Klaim hanya untuk pengeluaran sampai sekian hari ke belakang. */
    public const BACK_DAYS = 90;

    public const MAX_RECEIPTS = 5;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['spent_on' => 'date', 'amount' => 'float', 'decided_at' => 'datetime'];
    }

    public function registerMediaCollections(): void
    {
        // Struk dan nota: disk privat, dilayani lewat rute berotorisasi.
        $this->addMediaCollection('receipts')->useDisk('local');
    }

    /**
     * Pengaju melihat miliknya; pemegang klaim.kelola atau klaim.cairkan melihat semuanya; atasan melihat klaim bawahannya.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('klaim.kelola') || $user->can('klaim.cairkan')) {
            return $query;
        }
        $ids = $user->employeeIdsFor('klaim.kelola', 'klaim.setujui-tim');

        return $ids === null ? $query : $query->whereIn('employee_id', $ids);
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<FinanceVoucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FinanceVoucher::class, 'finance_voucher_id');
    }

    public static function problem(CarbonInterface $spentOn, float $amount): ?string
    {
        return match (true) {
            $spentOn->gt(Biz::today()) => 'Tanggal pengeluaran tidak boleh di masa depan.',
            $spentOn->lt(Biz::today()->subDays(self::BACK_DAYS)) => 'Klaim hanya bisa diajukan untuk pengeluaran paling lama '.self::BACK_DAYS.' hari lalu.',
            $amount < 1000 => 'Jumlah klaim minimal Rp1.000.',
            $amount > self::MAX_AMOUNT => 'Jumlah klaim paling banyak '.Money::rp(self::MAX_AMOUNT).' per pengajuan; pecah menjadi beberapa klaim bila lebih.',
            default => null,
        };
    }

    /**
     * Ajukan klaim beserta foto buktinya (wajib, 1–MAX_RECEIPTS berkas).
     *
     * @param  list<UploadedFile>  $receipts
     */
    public static function file(Employee $employee, CarbonInterface $spentOn, string $category, float $amount, string $description, array $receipts): self
    {
        isset(self::CATEGORIES[$category]) || throw new DomainException('Jenis klaim tidak dikenal.');
        ($problem = self::problem($spentOn, $amount)) && throw new DomainException($problem);
        (count($receipts) >= 1 && count($receipts) <= self::MAX_RECEIPTS) || throw new DomainException('Lampirkan 1 sampai '.self::MAX_RECEIPTS.' foto bukti (nota atau struk).');

        $claim = DB::transaction(function () use ($employee, $spentOn, $category, $amount, $description, $receipts) {
            $claim = static::create([
                'number' => DocumentNumber::next('KL'), 'employee_id' => $employee->id, 'spent_on' => $spentOn, 'category' => $category,
                'amount' => round($amount, 2), 'description' => $description,
            ]);
            foreach ($receipts as $file) {
                $claim->addMedia($file)->toMediaCollection('receipts');
            }

            return $claim;
        });

        $text = "{$employee->full_name}: klaim {$claim->amountLabel()} ({$claim->categoryLabel()}).";
        Bell::send($employee->manager?->user, 'Klaim biaya baru', $text, $claim->url());
        User::permission('klaim.kelola')->where('is_active', true)->get()->each(fn (User $u) => Bell::send($u, 'Klaim biaya baru', $text, $claim->url()));

        return $claim;
    }

    // --- Siapa boleh melakukan apa ------------------------------------------------------------------------------

    private function isOwner(User $user): bool
    {
        return $this->employee->user_id !== null && $this->employee->user_id === $user->id;
    }

    /** Pemegang izin penuh memutuskan semua; atasan hanya klaim bawahannya; tidak ada yang memutuskan klaimnya sendiri. */
    public function canDecideBy(User $user): bool
    {
        if ($this->status !== 'pending' || $this->isOwner($user)) {
            return false;
        }
        $mine = $user->employee;

        return $user->can('klaim.kelola') || ($user->can('klaim.setujui-tim') && $mine?->isSubordinate($this->employee));
    }

    public function canCancelBy(User $user): bool
    {
        return $this->status === 'pending' && ($this->isOwner($user) || $user->can('klaim.kelola'));
    }

    public function canSeeReceiptsBy(User $user): bool
    {
        return $this->isOwner($user) || $user->can('klaim.kelola') || $user->can('klaim.cairkan')
            || ($user->can('klaim.setujui-tim') && $user->employee?->isSubordinate($this->employee));
    }

    public function canVoucherBy(User $user): bool
    {
        return $this->status === 'approved' && ! $this->finance_voucher_id && $user->can('klaim.cairkan') && $user->can('voucher.buat');
    }

    // --- Keputusan ----------------------------------------------------------------------------------------------

    public function approve(User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Klaim tidak bisa disetujui oleh Anda.');
            $this->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });

        Bell::send($this->employee->user, 'Klaim biaya disetujui', "{$this->number}: {$this->amountLabel()} akan dibayarkan Keuangan.", $this->url());
        User::permission('klaim.cairkan')->where('is_active', true)->get()->each(
            fn (User $u) => Bell::send($u, 'Klaim biaya siap dibayar', "{$this->employee->full_name}: {$this->amountLabel()} ({$this->number}).", $this->url()),
        );
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            (filled($note) && $this->canDecideBy($by)) || throw new DomainException('Klaim tidak bisa ditolak (alasan wajib diisi).');
            $this->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });

        Bell::send($this->employee->user, 'Klaim biaya ditolak', "{$this->number}: $note", $this->url());
    }

    public function cancel(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canCancelBy($by) || throw new DomainException('Klaim tidak bisa dibatalkan.');
            $this->update(['status' => 'cancelled']);
        });
    }

    /** Voucher pembayaran (draf) ke rekening karyawan; jurnal terbentuk saat voucher ditandatangani. */
    public function createVoucher(User $by): FinanceVoucher
    {
        return DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canVoucherBy($by) || throw new DomainException('Voucher tidak bisa dibuat (klaim belum disetujui, sudah dibuat, atau Anda tidak berwenang).');

            $code = self::CATEGORIES[$this->category][1];
            $account = Account::where('code', $code)->first() ?? throw new DomainException("Akun $code belum ada di bagan akun.");
            $e = $this->employee;
            $voucher = FinanceVoucher::create([
                'maker_id' => $by->id, 'pay_to' => $e->bank_account_name ?: $e->full_name, 'bank_name' => $e->bank_name,
                'amount_in_words' => Money::words((int) round($this->amount)),
                'note' => "Klaim biaya {$this->number}: {$e->full_name}, {$this->categoryLabel()}, {$this->spent_on->translatedFormat('d M Y')}",
            ]);
            $voucher->items()->create(['acc_no' => $account->code, 'account_name' => $account->name, 'description' => $this->description, 'amount' => $this->amount]);
            $this->update(['finance_voucher_id' => $voucher->id]);

            return $voucher;
        });
    }

    // --- Tampilan -----------------------------------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    public function receiptList(): array
    {
        return array_values($this->getMedia('receipts')->map(fn ($m) => [
            'id' => $m->id, 'name' => $m->file_name, 'url' => route('admin.hr.expense-claims.receipts.show', [$this, $m->id]),
        ])->all());
    }

    public function categoryLabel(): string
    {
        return self::CATEGORIES[$this->category][0] ?? $this->category;
    }

    public function amountLabel(): string
    {
        return Money::rp($this->amount);
    }

    public function url(): string
    {
        return route('admin.hr.expense-claims.index');
    }

    /** Label tahap untuk karyawan: setelah disetujui, apakah sudah dibayar (voucher selesai) atau masih diproses. */
    public function paymentLabel(): ?string
    {
        return match (true) {
            $this->status !== 'approved' => null,
            $this->voucher?->status === 'signed' => 'Sudah dibayar',
            default => 'Menunggu pembayaran Keuangan',
        };
    }
}
