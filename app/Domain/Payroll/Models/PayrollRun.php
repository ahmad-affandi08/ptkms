<?php

namespace App\Domain\Payroll\Models;

use App\Models\Concerns\Audited;
use App\Models\User;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $year
 * @property int $month
 * @property string $title
 * @property string $status
 * @property CarbonInterface|null $pay_date
 * @property CarbonInterface|null $thr_reference
 * @property CarbonInterface|null $calculated_at
 * @property CarbonInterface|null $approved_at
 * @property CarbonInterface|null $paid_at
 * @property int|null $created_by
 * @property int|null $approved_by
 * @property int|null $paid_by
 *
 * Satu periode gaji (bulan): draf → dihitung → disetujui (dijurnalkan) → dibayar. */
class PayrollRun extends Model
{
    use Audited;

    public const STATUSES = ['draft' => 'Draf', 'calculated' => 'Sudah dihitung', 'approved' => 'Disetujui', 'paid' => 'Dibayar'];

    protected $attributes = ['status' => 'draft'];

    protected $fillable = ['year', 'month', 'title', 'status', 'pay_date', 'thr_reference', 'employee_count', 'total_gross', 'total_employer_bpjs', 'total_pph21', 'total_net',
        'created_by', 'approved_by', 'paid_by', 'calculated_at', 'approved_at', 'paid_at', 'notes'];

    protected function casts(): array
    {
        return [
            'pay_date' => 'date', 'thr_reference' => 'date', 'calculated_at' => 'datetime', 'approved_at' => 'datetime', 'paid_at' => 'datetime',
            'total_gross' => 'decimal:2', 'total_employer_bpjs' => 'decimal:2', 'total_pph21' => 'decimal:2', 'total_net' => 'decimal:2',
        ];
    }

    /** Draf dan yang sudah dihitung masih bisa diubah dan dihitung ulang; setelah disetujui terkunci. */
    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'calculated'], true);
    }

    /**
     * Periode ini dibaca ulang dengan kunci dan harus masih bisa diubah; panggil di dalam transaksi. Menutup celah hitung ulang, hapus, atau
     * penyesuaian yang berjalan bersamaan dengan persetujuan (slip berubah setelah jurnal gaji terbentuk).
     */
    public static function lockEditable(self $run, string $message = 'Periode yang sudah disetujui tidak bisa diubah.'): self
    {
        $fresh = static::lockForUpdate()->findOrFail($run->id);
        $fresh->isEditable() || throw new DomainException($message);

        return $fresh;
    }

    /** Slip hanya terlihat oleh karyawannya setelah periode disetujui. */
    public function isPublished(): bool
    {
        return in_array($this->status, ['approved', 'paid'], true);
    }

    /**
     * @param  Builder<PayrollRun>  $query
     * @return Builder<PayrollRun>
     */
    public function scopePublished(Builder $query): Builder
    {
        return $query->whereIn('status', ['approved', 'paid']);
    }

    /** @return HasMany<Payslip, $this> */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /** @return HasMany<PayrollAdjustment, $this> */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayrollAdjustment::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }
}
