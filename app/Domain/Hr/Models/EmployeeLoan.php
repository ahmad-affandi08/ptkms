<?php

namespace App\Domain\Hr\Models;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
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
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Pinjaman karyawan. Alur: diajukan → atasan atau SDM menyetujui (cicilan mulai bulan gaji berikutnya) → Keuangan membuat voucher pencairan
 * (debit Piutang Karyawan) → setiap periode gaji memotong cicilan otomatis (jenis "kasbon", jurnal gaji mengkredit Piutang Karyawan) → lunas.
 * Cicilan baru dipotong setelah voucher dibuat; tercatat sebagai pembayaran saat periode gajinya disetujui.
 *
 * @property CarbonInterface|null $decided_at
 */
class EmployeeLoan extends Model
{
    use Audited, LocksRow;

    public const STATUSES = ['pending' => 'Menunggu', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'cancelled' => 'Dibatalkan'];

    public const MAX_AMOUNT = 50_000_000;

    public const MIN_AMOUNT = 100_000;

    public const MAX_INSTALLMENTS = 12;

    /** Pinjaman paling banyak sekian kali upah tetap sebulan. */
    public const WAGE_MULTIPLE = 3;

    /** Paling banyak berapa kali cicilan satu pinjaman boleh ditunda. */
    public const MAX_SKIPS = 2;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'float', 'monthly' => 'float', 'decided_at' => 'datetime'];
    }

    /**
     * Pengaju melihat miliknya; pemegang pinjaman.kelola atau pinjaman.cairkan melihat semuanya; atasan melihat milik bawahannya.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    public function scopeVisibleTo(Builder $query, User $user): Builder
    {
        if ($user->can('pinjaman.kelola') || $user->can('pinjaman.cairkan')) {
            return $query;
        }
        $ids = $user->employeeIdsFor('pinjaman.kelola', 'pinjaman.setujui-tim');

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

    /** @return HasMany<LoanRepayment, $this> */
    public function repayments(): HasMany
    {
        return $this->hasMany(LoanRepayment::class);
    }

    /** @return HasMany<LoanSkip, $this> */
    public function skips(): HasMany
    {
        return $this->hasMany(LoanSkip::class);
    }

    // --- Saldo --------------------------------------------------------------------------------------------------

    public function repaid(): float
    {
        return round((float) $this->repayments()->sum('amount'), 2);
    }

    public function remaining(): float
    {
        return max(0.0, round($this->amount - $this->repaid(), 2));
    }

    public function isSettled(): bool
    {
        return $this->status === 'approved' && $this->finance_voucher_id !== null && $this->remaining() <= 0;
    }

    /** Cicilan per bulan: dibulatkan ke atas ke rupiah penuh. */
    public static function monthlyFor(float $amount, int $installments): float
    {
        return (float) ceil($amount / max(1, $installments));
    }

    /** Pinjaman yang masih berjalan (menunggu keputusan, atau disetujui dan belum lunas): satu karyawan satu pinjaman. */
    public static function openFor(Employee $employee): ?self
    {
        return static::where('employee_id', $employee->id)->whereIn('status', ['pending', 'approved'])->get()
            ->first(fn (self $l) => $l->status === 'pending' || ! $l->isSettled());
    }

    public static function problem(Employee $employee, float $amount, int $installments): ?string
    {
        $wage = $employee->compensation ? PayrollCalculator::fixedWage($employee) : 0;
        $cap = (int) min(self::MAX_AMOUNT, $wage * self::WAGE_MULTIPLE);

        return match (true) {
            $wage <= 0 => 'Data gaji Anda belum diisi, jadi cicilan belum bisa dipotong dari slip. Hubungi SDM.',
            $amount < self::MIN_AMOUNT => 'Jumlah pinjaman minimal '.Money::rp(self::MIN_AMOUNT).'.',
            $amount > $cap => 'Jumlah pinjaman paling banyak '.Money::rp($cap).' ('.self::WAGE_MULTIPLE.' kali upah tetap sebulan).',
            $installments < 1 || $installments > self::MAX_INSTALLMENTS => 'Lama cicilan 1 sampai '.self::MAX_INSTALLMENTS.' bulan.',
            default => null,
        };
    }

    // --- Pengajuan dan keputusan --------------------------------------------------------------------------------

    public static function file(Employee $employee, float $amount, int $installments, string $reason): self
    {
        ($problem = self::problem($employee, $amount, $installments)) && throw new DomainException($problem);

        $loan = DB::transaction(function () use ($employee, $amount, $installments, $reason) {
            // Karyawan dikunci supaya dua pengajuan bersamaan tidak sama-sama lolos cek "satu pinjaman".
            Employee::lockForUpdate()->findOrFail($employee->id);
            self::openFor($employee) && throw new DomainException('Masih ada pinjaman yang berjalan atau menunggu keputusan; ajukan lagi setelah lunas.');

            return static::create([
                'number' => DocumentNumber::next('PJ'), 'employee_id' => $employee->id, 'amount' => round($amount, 2), 'installments' => $installments,
                'monthly' => self::monthlyFor($amount, $installments), 'reason' => $reason,
            ]);
        });

        $text = "{$employee->full_name}: pinjaman {$loan->amountLabel()} dicicil {$installments} bulan.";
        Bell::send($employee->manager?->user, 'Pengajuan pinjaman baru', $text, $loan->url());
        User::permission('pinjaman.kelola')->where('is_active', true)->get()->each(fn (User $u) => Bell::send($u, 'Pengajuan pinjaman baru', $text, $loan->url()));

        return $loan;
    }

    private function isOwner(User $user): bool
    {
        return $this->employee->user_id !== null && $this->employee->user_id === $user->id;
    }

    public function canDecideBy(User $user): bool
    {
        if ($this->status !== 'pending' || $this->isOwner($user)) {
            return false;
        }

        return $user->can('pinjaman.kelola') || ($user->can('pinjaman.setujui-tim') && $user->employee?->isSubordinate($this->employee));
    }

    public function canCancelBy(User $user): bool
    {
        return $this->status === 'pending' && ($this->isOwner($user) || $user->can('pinjaman.kelola'));
    }

    public function canVoucherBy(User $user): bool
    {
        return $this->status === 'approved' && ! $this->finance_voucher_id && $user->can('pinjaman.cairkan') && $user->can('voucher.buat');
    }

    public function approve(User $by, ?string $note = null): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            $this->canDecideBy($by) || throw new DomainException('Pinjaman tidak bisa disetujui oleh Anda.');
            $start = Biz::today()->startOfMonth()->addMonthNoOverflow();
            $this->update(['status' => 'approved', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note, 'start_year' => $start->year, 'start_month' => $start->month]);
        });

        Bell::send($this->employee->user, 'Pinjaman disetujui', "{$this->number}: {$this->amountLabel()} akan dicairkan Keuangan; cicilan mulai {$this->startLabel()}.", $this->url());
        User::permission('pinjaman.cairkan')->where('is_active', true)->get()->each(
            fn (User $u) => Bell::send($u, 'Pinjaman karyawan siap dicairkan', "{$this->employee->full_name}: {$this->amountLabel()} ({$this->number}).", $this->url()),
        );
    }

    public function reject(User $by, string $note): void
    {
        DB::transaction(function () use ($by, $note) {
            $this->lockFresh();
            (filled($note) && $this->canDecideBy($by)) || throw new DomainException('Pinjaman tidak bisa ditolak (alasan wajib diisi).');
            $this->update(['status' => 'rejected', 'decided_by' => $by->id, 'decided_at' => now(), 'decision_note' => $note]);
        });

        Bell::send($this->employee->user, 'Pinjaman ditolak', "{$this->number}: $note", $this->url());
    }

    public function cancel(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canCancelBy($by) || throw new DomainException('Pinjaman tidak bisa dibatalkan.');
            $this->update(['status' => 'cancelled']);
        });
    }

    /** Voucher pencairan (draf): debit Piutang Karyawan; jurnal terbentuk saat voucher ditandatangani. Cicilan mulai dipotong setelah voucher ada. */
    public function createVoucher(User $by): FinanceVoucher
    {
        return DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canVoucherBy($by) || throw new DomainException('Voucher tidak bisa dibuat (pinjaman belum disetujui, sudah dibuat, atau Anda tidak berwenang).');

            $account = AccountingSettings::account('employee_receivable');
            $e = $this->employee;
            $voucher = FinanceVoucher::create([
                'maker_id' => $by->id, 'pay_to' => $e->bank_account_name ?: $e->full_name, 'bank_name' => $e->bank_name,
                'amount_in_words' => Money::words((int) round($this->amount)),
                'note' => "Pinjaman karyawan {$this->number}: {$e->full_name}, {$this->installments} cicilan",
            ]);
            $voucher->items()->create(['acc_no' => $account->code, 'account_name' => $account->name, 'description' => "Pinjaman {$e->full_name}", 'amount' => $this->amount]);
            $this->update(['finance_voucher_id' => $voucher->id]);

            return $voucher;
        });
    }

    // --- Potongan gaji ------------------------------------------------------------------------------------------

    /** Karyawan keluar pada atau sebelum akhir bulan periode ini (tanggal berhenti sudah diisi): sisa pinjaman dilunasi dari gaji terakhir. */
    public function settlesIn(PayrollRun $run): bool
    {
        $end = $this->employee->end_date;

        return $end !== null && $end->lte(Carbon::create($run->year, $run->month, 1)->endOfMonth());
    }

    /** Cicilan yang jatuh pada periode gaji ini (0 bila belum waktunya, belum dicairkan, ditunda, atau sudah lunas); gaji terakhir karyawan keluar = seluruh sisa. */
    public function installmentFor(PayrollRun $run): float
    {
        if ($this->status !== 'approved' || $this->finance_voucher_id === null || $this->start_year === null) {
            return 0.0;
        }
        if ($this->settlesIn($run)) {
            return $this->remaining();
        }
        $due = ($run->year * 12 + $run->month) >= ($this->start_year * 12 + (int) $this->start_month);
        $skipped = $this->skips()->where('year', $run->year)->where('month', $run->month)->exists();

        return $due && ! $skipped ? min($this->monthly, $this->remaining()) : 0.0;
    }

    /** Label cicilan ke-n, mis. "Cicilan pinjaman PJ/… (3/10)"; n melewati total bila ada cicilan yang ditunda. */
    public function installmentLabel(bool $settlement = false): string
    {
        if ($settlement) {
            return "Pelunasan pinjaman {$this->number} (karyawan keluar)";
        }
        $n = $this->repayments()->count() + 1;

        return "Cicilan pinjaman {$this->number} (".$n.'/'.max($n, $this->installments).')';
    }

    // --- Tunda cicilan -----------------------------------------------------------------------------------------

    /** Periode gaji berikutnya yang cicilannya masih bisa ditunda: belum ditunda dan belum ada periode yang disetujui untuk bulan itu. */
    public function nextDueMonth(): ?Carbon
    {
        if ($this->stage() !== 'running') {
            return null;
        }
        $closed = PayrollRun::whereIn('status', ['approved', 'paid'])->get(['year', 'month'])->map(fn (PayrollRun $r) => $r->year * 12 + $r->month)->all();
        $skipped = $this->skips()->get(['year', 'month'])->map(fn (LoanSkip $k) => $k->year * 12 + $k->month)->all();
        $month = Carbon::create($this->start_year, (int) $this->start_month, 1);
        for ($i = 0; $i < 36; $i++, $month = $month->copy()->addMonthNoOverflow()) {
            $key = $month->year * 12 + $month->month;
            if (! in_array($key, $closed, true) && ! in_array($key, $skipped, true)) {
                return $month;
            }
        }

        return null;
    }

    public function canPostponeBy(User $user): bool
    {
        return $user->can('pinjaman.kelola') && $this->employee->end_date === null
            && $this->skips()->count() < self::MAX_SKIPS && $this->nextDueMonth() !== null;
    }

    /** Tunda cicilan periode berikutnya; periode itu bila sudah dihitung jadi basi sehingga harus dihitung ulang sebelum disetujui. */
    public function postpone(User $by): Carbon
    {
        $month = DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->canPostponeBy($by) || throw new DomainException('Cicilan tidak bisa ditunda (sudah ditunda '.self::MAX_SKIPS.' kali, belum berjalan, atau karyawan sudah punya tanggal keluar).');
            $month = $this->nextDueMonth() ?? throw new DomainException('Tidak ada periode yang bisa ditunda.');
            LoanSkip::create(['employee_loan_id' => $this->id, 'year' => $month->year, 'month' => $month->month, 'created_by' => $by->id]);
            PayrollAdjustment::where('employee_loan_id', $this->id)->whereHas('run', fn ($q) => $q->where('year', $month->year)->where('month', $month->month))->update(['updated_at' => now()]);

            return $month;
        });

        Bell::send($this->employee->user, 'Cicilan pinjaman ditunda', "{$this->number}: cicilan {$month->translatedFormat('F Y')} tidak dipotong; sisa pinjaman tetap {$this->amountLabel()} dikurangi yang sudah dibayar.", $this->url());

        return $month;
    }

    /**
     * Isi ulang potongan cicilan otomatis periode ini (panggil di dalam transaksi hitung, periode terkunci): buang yang lama, buat yang baru.
     *
     * @param  Collection<int, int>|list<int>  $employeeIds
     */
    public static function syncDeductions(PayrollRun $run, Collection|array $employeeIds): void
    {
        $run->adjustments()->whereNotNull('employee_loan_id')->delete();
        $loans = static::with('employee')->where('status', 'approved')->whereNotNull('finance_voucher_id')->whereIn('employee_id', $employeeIds)->get();
        foreach ($loans as $loan) {
            $amount = $loan->installmentFor($run);
            $amount > 0 && $run->adjustments()->create([
                'employee_id' => $loan->employee_id, 'employee_loan_id' => $loan->id, 'kind' => 'deduction', 'type' => 'kasbon', 'taxable' => false,
                'label' => $loan->installmentLabel($loan->settlesIn($run)), 'amount' => $amount,
            ]);
        }
    }

    /** Catat cicilan periode ini sebagai terbayar (dipanggil saat periode gaji disetujui, setelah itu slipnya terkunci). */
    public static function recordRepayments(PayrollRun $run): void
    {
        /** @var Collection<int, PayrollAdjustment> $rows */
        $rows = $run->adjustments()->whereNotNull('employee_loan_id')->get();
        foreach ($rows as $adj) {
            LoanRepayment::updateOrCreate(['employee_loan_id' => $adj->employee_loan_id, 'payroll_run_id' => $run->id], ['amount' => $adj->amount]);
        }
    }

    // --- Tampilan -----------------------------------------------------------------------------------------------

    public function amountLabel(): string
    {
        return Money::rp($this->amount);
    }

    public function startLabel(): string
    {
        return $this->start_year ? Carbon::create($this->start_year, (int) $this->start_month, 1)->translatedFormat('F Y') : '-';
    }

    public function url(): string
    {
        return route('admin.hr.employee-loans.index');
    }

    /** Tahap untuk karyawan dan daftar: menunggu, menunggu pencairan, berjalan (n dari m), atau lunas. */
    public function stage(): string
    {
        return match (true) {
            $this->status !== 'approved' => $this->status,
            $this->finance_voucher_id === null => 'disbursing',
            $this->isSettled() => 'settled',
            default => 'running',
        };
    }

    public const STAGES = ['disbursing' => 'Menunggu pencairan', 'running' => 'Dicicil', 'settled' => 'Lunas'];
}
