<?php

namespace App\Domain\Hr\Models;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Hr\Support\TripSettings;
use App\Domain\Sales\Models\SalesOrder;
use App\Models\Concerns\Audited;
use App\Models\User;
use App\Support\Bell;
use App\Support\DocumentNumber;
use App\Support\Money;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\LogOptions;

/**
 * Pengajuan perjalanan dinas dan uang mukanya (menggantikan formulir 001/HR/Form/2025).
 *
 * Alur: draft → menunggu atasan (1) → menunggu persetujuan akhir (2, bila ditunjuk) → disetujui → voucher pencairan oleh Keuangan.
 * Total uang muka selalu dihitung di server dari rincian per hari, hotel, dan uang makan; angka dari klien tidak dipercaya.
 *
 * @property CarbonInterface $requested_on
 * @property CarbonInterface $depart_on
 * @property CarbonInterface $return_on
 * @property CarbonInterface|null $go_date
 * @property CarbonInterface|null $back_date
 * @property CarbonInterface|null $submitted_at
 * @property CarbonInterface|null $step1_at
 * @property CarbonInterface|null $step2_at
 * @property CarbonInterface|null $rejected_at
 * @property list<string>|null $divisions
 * @property list<int>|null $types
 * @property list<string>|null $transport
 */
class BusinessTrip extends Model
{
    use Audited { getActivitylogOptions as private auditedOptions; }

    public const STATUSES = [
        'draft' => 'Draft', 'pending_1' => 'Menunggu atasan', 'pending_2' => 'Menunggu persetujuan akhir',
        'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan',
    ];

    public const DIVISIONS = ['product' => 'Product', 'sales' => 'Sales', 'service' => 'Service', 'other' => 'Lain-lain'];

    public const TYPES = [
        1 => 'Presentasi', 2 => 'Mapping', 3 => 'Event', 4 => 'Survey (pemasangan alat)', 5 => 'Instalasi / training',
        6 => 'Pengiringan dana', 7 => 'Service alat', 8 => 'Maintenance', 9 => 'Lain-lain',
    ];

    /** Jenis yang mewajibkan Nomor SO (bagian B formulir: instalasi / training). */
    public const SO_REQUIRED_TYPES = [5];

    public const TRANSPORTS = ['plane' => 'Pesawat', 'train' => 'Kereta api', 'travel' => 'Travel', 'private' => 'Kendaraan pribadi'];

    public const PAY_METHODS = ['transfer' => 'Transfer bank', 'cash' => 'Tunai'];

    /** Akun beban untuk voucher pencairan (Beban Perjalanan dan Transportasi). */
    public const EXPENSE_ACCOUNT = '6300';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'requested_on' => 'date', 'depart_on' => 'date', 'return_on' => 'date', 'go_date' => 'date', 'back_date' => 'date',
            'divisions' => 'array', 'types' => 'array', 'transport' => 'array',
            'hotel_rate' => 'float', 'hotel_by_office' => 'boolean', 'meal_rate' => 'float',
            'days_total' => 'float', 'hotel_total' => 'float', 'meal_total' => 'float', 'total_advance' => 'float',
            'account_no' => 'encrypted',
            'submitted_at' => 'datetime', 'step1_at' => 'datetime', 'step2_at' => 'datetime', 'rejected_at' => 'datetime',
        ];
    }

    /** Nomor rekening terenkripsi di database, jadi tidak boleh masuk log audit sebagai teks biasa. */
    public function getActivitylogOptions(): LogOptions
    {
        return $this->auditedOptions()->logExcept(['account_no', 'updated_at']);
    }

    /**
     * Pengaju melihat miliknya; pemegang perjalanan.lihat-semua melihat semuanya; atasan yang ditunjuk melihat pengajuan yang sudah dikirim kepadanya.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        $ids = $user->employeeIdsFor('perjalanan.lihat-semua');

        return $ids === null ? $query : $query->where(fn (Builder $q) => $q->whereIn('employee_id', $ids)
            ->orWhere(fn (Builder $a) => $a->where('status', '!=', 'draft')->where(fn (Builder $w) => $w->where('approver1_id', $user->id)->orWhere('approver2_id', $user->id))));
    }

    /** @return BelongsTo<Employee, $this> */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /** @return BelongsTo<SalesOrder, $this> */
    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    /** @return BelongsTo<User, $this> */
    public function approver1(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver1_id');
    }

    /** @return BelongsTo<User, $this> */
    public function approver2(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approver2_id');
    }

    /** @return BelongsTo<User, $this> */
    public function rejecter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'rejected_by');
    }

    /** @return BelongsTo<FinanceVoucher, $this> */
    public function voucher(): BelongsTo
    {
        return $this->belongsTo(FinanceVoucher::class, 'finance_voucher_id');
    }

    /** @return HasMany<BusinessTripDay, $this> */
    public function days(): HasMany
    {
        return $this->hasMany(BusinessTripDay::class)->orderBy('position')->orderBy('date');
    }

    // --- Hitungan -----------------------------------------------------------------------------------------------

    /** Lama perjalanan dalam hari (berangkat dan pulang dihitung). */
    public static function spanDays(CarbonInterface $from, CarbonInterface $to): int
    {
        return (int) $from->copy()->startOfDay()->diffInDays($to->copy()->startOfDay()) + 1;
    }

    /** Hitung ulang semua total dari baris hari yang tersimpan; panggil setelah hari, hotel, atau uang makan berubah. */
    public function recalculate(): void
    {
        $days = round((float) $this->days()->get()->sum(fn (BusinessTripDay $d) => $d->total()), 2);
        $hotel = round($this->hotel_nights * $this->hotel_rate, 2);
        $meal = round($this->meal_days * $this->meal_rate, 2);

        $this->update(['days_total' => $days, 'hotel_total' => $hotel, 'meal_total' => $meal, 'total_advance' => round($days + $hotel + $meal, 2)]);
    }

    /**
     * Jumlah biaya per kolom (bagian F) untuk subtotal dan voucher.
     *
     * @return array<string, float>
     */
    public function costTotals(): array
    {
        $days = $this->days;

        return array_map(fn (string $col) => round((float) $days->sum($col), 2), array_combine(array_keys(BusinessTripDay::COSTS), array_keys(BusinessTripDay::COSTS)));
    }

    // --- Atasan -------------------------------------------------------------------------------------------------

    /**
     * Akun yang boleh dipilih sebagai atasan penyetuju.
     *
     * @return Builder<User>
     */
    public static function approverOptions(): Builder
    {
        return User::permission('perjalanan.setujui')->where('is_active', true)->orderBy('name');
    }

    /**
     * Atasan bawaan: atasan langsung karyawan (bila ia boleh menyetujui) dan atasan akhir dari pengaturan.
     *
     * @return array{0: int|null, 1: int|null}
     */
    public static function defaultApprovers(Employee $employee): array
    {
        $allowed = fn (?User $u) => $u && $u->is_active && $u->id !== $employee->user_id && $u->can('perjalanan.setujui') ? $u->id : null;
        $first = $allowed($employee->manager?->user);
        $final = TripSettings::get('final_approver_id');
        $second = $final ? $allowed(User::find((int) $final)) : null;

        return $first ? [$first, $second !== $first ? $second : null] : [$second, null];
    }

    // --- Menyimpan ----------------------------------------------------------------------------------------------

    /**
     * Simpan pengajuan (baru atau perubahan draf/yang ditolak) beserta rincian harinya; total dihitung ulang. Pengajuan yang ditolak kembali menjadi draf.
     *
     * @param  array<string, mixed>  $data  kolom pengajuan (sudah tervalidasi)
     * @param  list<array<string, mixed>>  $days
     */
    public static function store(Employee $employee, array $data, array $days, ?self $trip = null): self
    {
        return DB::transaction(function () use ($employee, $data, $days, $trip) {
            $trip = $trip ? static::lockForUpdate()->findOrFail($trip->id) : new self;
            $trip->exists && ! in_array($trip->status, ['draft', 'rejected'], true) && throw new DomainException('Pengajuan ini sudah diproses dan tidak bisa diubah.');

            $trip->fill([...$data, 'employee_id' => $employee->id, 'requested_on' => $trip->requested_on ?? today(), 'status' => 'draft',
                'rejected_by' => null, 'rejected_at' => null, 'reject_note' => null, 'step1_at' => null, 'step1_note' => null, 'step2_at' => null, 'step2_note' => null])->save();

            $trip->days()->delete();
            foreach ($days as $i => $day) {
                $trip->days()->create([...$day, 'position' => $i]);
            }
            $trip->unsetRelation('days');
            $trip->recalculate();

            return $trip->refresh();
        });
    }

    public function submit(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canEditBy($by) || throw new DomainException('Pengajuan ini tidak bisa dikirim oleh Anda.');
            $this->approver1_id || throw new DomainException('Pilih atasan penyetuju sebelum mengirim.');
            $this->days()->exists() || throw new DomainException('Isi minimal satu hari perjalanan.');

            $this->update([
                'number' => $this->number ?? DocumentNumber::next('PD'), 'status' => 'pending_1', 'submitted_at' => now(),
                'rejected_by' => null, 'rejected_at' => null, 'reject_note' => null, 'step1_at' => null, 'step1_note' => null, 'step2_at' => null, 'step2_note' => null,
            ]);
        });

        $this->notifyApprover($this->approver1, "{$this->employee->full_name} mengajukan perjalanan dinas ke {$this->destinationLabel()}.");
    }

    // --- Siapa boleh melakukan apa ------------------------------------------------------------------------------

    private function isOwner(User $user): bool
    {
        return $this->employee->user_id !== null && $this->employee->user_id === $user->id;
    }

    /** Pemilik boleh mengubah selama draf atau setelah ditolak (diperbaiki lalu dikirim lagi). */
    public function canEditBy(User $user): bool
    {
        return $this->isOwner($user) && in_array($this->status, ['draft', 'rejected'], true);
    }

    /** Atasan pada tahap yang sedang berjalan, bukan pengaju sendiri, dan masih memegang izin menyetujui. */
    public function canDecideBy(User $user): bool
    {
        if ($this->isOwner($user) || ! $user->can('perjalanan.setujui')) {
            return false;
        }

        return ($this->status === 'pending_1' && $this->approver1_id === $user->id) || ($this->status === 'pending_2' && $this->approver2_id === $user->id);
    }

    /** Pemilik membatalkan sebelum uang muka dicairkan; pemegang lihat-semua juga boleh (mis. SDM) selama belum ada voucher. */
    public function canCancelBy(User $user): bool
    {
        return in_array($this->status, ['draft', 'pending_1', 'pending_2', 'rejected', 'approved'], true)
            && ! $this->finance_voucher_id && ($this->isOwner($user) || $user->can('perjalanan.lihat-semua'));
    }

    public function canVoucherBy(User $user): bool
    {
        return $this->status === 'approved' && ! $this->finance_voucher_id && $this->total_advance > 0 && $user->can('perjalanan.cairkan') && $user->can('voucher.buat');
    }

    // --- Keputusan ----------------------------------------------------------------------------------------------

    public function approve(User $by, ?string $note = null): void
    {
        $next = DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Pengajuan tidak bisa disetujui oleh Anda.');

            if ($this->status === 'pending_1') {
                $second = $this->approver2_id && $this->approver2_id !== $this->approver1_id;
                $this->update(['step1_at' => now(), 'step1_note' => $note, 'status' => $second ? 'pending_2' : 'approved']);

                return $second ? 'second' : 'done';
            }
            $this->update(['step2_at' => now(), 'step2_note' => $note, 'status' => 'approved']);

            return 'done';
        });

        if ($next === 'second') {
            $this->notifyApprover($this->approver2, "{$this->employee->full_name}: perjalanan dinas ke {$this->destinationLabel()} menunggu persetujuan akhir Anda.");

            return;
        }
        Bell::send($this->employee->user, 'Perjalanan dinas disetujui', "Perjalanan ke {$this->destinationLabel()} disetujui. Uang muka {$this->amountLabel()} akan diproses Keuangan.", $this->url());
        User::permission('perjalanan.cairkan')->where('is_active', true)->get()->each(
            fn (User $u) => Bell::send($u, 'Uang muka perjalanan dinas', "{$this->employee->full_name}: {$this->amountLabel()} siap dicairkan ({$this->number}).", $this->url()),
        );
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            (filled($note) && $this->canDecideBy($by)) || throw new DomainException('Pengajuan tidak bisa ditolak (alasan wajib diisi).');
            $this->update(['status' => 'rejected', 'rejected_by' => $by->id, 'rejected_at' => now(), 'reject_note' => $note]);
        });

        Bell::send($this->employee->user, 'Perjalanan dinas ditolak', "Perjalanan ke {$this->destinationLabel()}: $note", $this->url());
    }

    public function cancel(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canCancelBy($by) || throw new DomainException('Pengajuan tidak bisa dibatalkan (mungkin uang muka sudah diproses).');
            $this->update(['status' => 'cancelled']);
        });
    }

    /**
     * Voucher pembayaran (draf) untuk uang muka: satu baris per kelompok biaya ke akun Beban Perjalanan dan Transportasi.
     * Voucher lalu melewati alur pembuat, pemeriksa, dan penandatangan seperti biasa; jurnalnya terbentuk saat ditandatangani.
     */
    public function createVoucher(User $by): FinanceVoucher
    {
        return DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canVoucherBy($by) || throw new DomainException('Voucher tidak bisa dibuat (belum disetujui, sudah dibuat, atau Anda tidak berwenang).');
            $account = Account::where('code', self::EXPENSE_ACCOUNT)->first() ?? throw new DomainException('Akun '.self::EXPENSE_ACCOUNT.' (Beban Perjalanan dan Transportasi) belum ada di bagan akun.');

            $totals = $this->costTotals();
            $lines = [
                'Transportasi (bus, travel, kereta, ojek, taksi, sewa kendaraan)' => $totals['cost_transit'] + $totals['cost_local'] + $totals['cost_rental'],
                'BBM, parkir, dan tol' => $totals['cost_fuel'] + $totals['cost_toll'],
                'Biaya lain-lain' => $totals['cost_other'],
                "Hotel {$this->hotel_nights} malam" => $this->hotel_total,
                "Uang makan {$this->meal_days} hari" => $this->meal_total,
            ];

            $voucher = FinanceVoucher::create([
                'maker_id' => $by->id, 'pay_to' => $this->account_name ?: $this->employee->full_name, 'bank_name' => $this->pay_method === 'transfer' ? $this->bank_name : null,
                'amount_in_words' => Money::words((int) round($this->total_advance)),
                'note' => "Uang muka perjalanan dinas {$this->number}: {$this->employee->full_name}, {$this->destinationLabel()}, {$this->depart_on->translatedFormat('d M Y')} – {$this->return_on->translatedFormat('d M Y')}",
            ]);
            foreach ($lines as $description => $amount) {
                $amount > 0 && $voucher->items()->create(['acc_no' => $account->code, 'account_name' => $account->name, 'description' => $description, 'amount' => $amount]);
            }
            $this->update(['finance_voucher_id' => $voucher->id]);

            return $voucher;
        });
    }

    // --- Pembantu -----------------------------------------------------------------------------------------------

    /** Baca ulang baris ini dengan kunci tulis (hanya di dalam transaksi), supaya keputusan memakai data terbaru dan klik ganda tidak lolos. */
    private function lockFresh(): void
    {
        $this->setRawAttributes(static::lockForUpdate()->findOrFail($this->id)->getAttributes(), true);
    }

    public function url(): string
    {
        return route('admin.hr.business-trips.show', $this);
    }

    public function amountLabel(): string
    {
        return Money::rp($this->total_advance);
    }

    /** Kota tujuan, dari baris hari: "Makassar" atau "Makassar, Surabaya". */
    public function destinationLabel(): string
    {
        $cities = $this->days()->pluck('city')->map(fn ($c) => trim((string) $c))->filter()->unique()->values();

        return $cities->isEmpty() ? '-' : $cities->implode(', ');
    }

    private function notifyApprover(?User $approver, string $text): void
    {
        Bell::send($approver, 'Perjalanan dinas menunggu persetujuan', $text, $this->url());
    }
}
