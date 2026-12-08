<?php

namespace App\Domain\Accounting\Models;

use App\Models\Concerns\Audited;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Anggaran tahunan per akun (pendapatan, harga pokok, dan beban) dengan angka per bulan. Dibandingkan dengan realisasi dari buku besar di laporan Realisasi Anggaran.
 *
 * @property int $year
 * @property string $name
 */
class Budget extends Model
{
    use Audited;

    /** Jenis akun yang boleh dianggarkan. */
    public const TYPES = ['revenue', 'cogs', 'expense'];

    protected $guarded = [];

    /** @return HasMany<BudgetLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BudgetLine::class);
    }

    /**
     * Ganti seluruh baris anggaran: tiap akun dengan 12 angka bulanan (baris yang semuanya nol tidak disimpan).
     *
     * @param  array<int, array{account_id: int|string, months: list<float|int|string>}>  $rows
     */
    public function replaceLines(array $rows): void
    {
        DB::transaction(function () use ($rows) {
            $this->lines()->delete();
            foreach ($rows as $row) {
                foreach ($row['months'] as $i => $amount) {
                    $amount = round((float) $amount, 2);
                    $amount != 0.0 && $this->lines()->create(['account_id' => (int) $row['account_id'], 'month' => $i + 1, 'amount' => $amount]);
                }
            }
        });
    }
}
