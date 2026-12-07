<?php

namespace App\Domain\Accounting\Models;

use App\Models\Concerns\Audited;
use App\Models\Concerns\LocksRow;
use App\Models\User;
use App\Support\Biz;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use DomainException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Rekonsiliasi rekening bank: baris jurnal akun bank yang sudah tercermin di rekening koran ditandai (cleared). Saldo terekonsiliasi =
 * saldo yang sudah direkonsiliasi sebelumnya + total baris yang ditandai; selesai bila sama dengan saldo akhir rekening koran.
 *
 * @property CarbonInterface $statement_date
 * @property float $statement_balance
 * @property float $opening_balance
 * @property string $status
 * @property CarbonInterface|null $completed_at
 */
class BankReconciliation extends Model
{
    use Audited, LocksRow;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['statement_date' => 'date', 'statement_balance' => 'float', 'opening_balance' => 'float', 'completed_at' => 'datetime'];
    }

    /** @return BelongsTo<Account, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<BankReconciliationLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(BankReconciliationLine::class);
    }

    /** @return HasMany<BankStatementLine, $this> */
    public function statementLines(): HasMany
    {
        return $this->hasMany(BankStatementLine::class)->orderBy('date')->orderBy('id');
    }

    public function isDraft(): bool
    {
        return $this->status === 'draft';
    }

    /** Selisih bertanda baris jurnal untuk akun bank: debit menambah saldo, kredit mengurangi. */
    public static function signed(JournalLine $line): float
    {
        return round($line->debit - $line->credit, 2);
    }

    /** Total baris yang sudah ditandai di rekonsiliasi ini. */
    public function clearedTotal(): float
    {
        return round((float) $this->lines()->join('journal_lines', 'journal_lines.id', '=', 'bank_reconciliation_lines.journal_line_id')
            ->selectRaw('COALESCE(SUM(journal_lines.debit - journal_lines.credit), 0) as total')->value('total'), 2);
    }

    public function reconciledBalance(): float
    {
        return round($this->opening_balance + $this->clearedTotal(), 2);
    }

    /** Saldo akhir rekening koran dikurangi saldo terekonsiliasi: harus nol agar bisa diselesaikan. */
    public function difference(): float
    {
        return round($this->statement_balance - $this->reconciledBalance(), 2);
    }

    /** Saldo rekening koran dari rekonsiliasi selesai terakhir akun ini (awal rekonsiliasi berikutnya), atau null bila belum ada. */
    public static function lastCompleted(int $accountId): ?self
    {
        return static::query()->where('account_id', $accountId)->where('status', 'completed')->orderByDesc('statement_date')->orderByDesc('id')->first();
    }

    /**
     * Baris jurnal akun bank sampai tanggal rekening koran yang belum masuk rekonsiliasi lain, beserta penanda sudah ditandai di rekonsiliasi ini.
     *
     * @return list<array{id: int, date: string, number: string, journal_id: int, memo: string|null, description: string, amount: float, cleared: bool}>
     */
    public function candidates(int $limit = 500): array
    {
        $rows = DB::table('journal_lines as jl')
            ->join('journals as j', 'j.id', '=', 'jl.journal_id')
            ->leftJoin('bank_reconciliation_lines as brl', 'brl.journal_line_id', '=', 'jl.id')
            ->where('jl.account_id', $this->account_id)
            ->whereDate('j.date', '<=', $this->statement_date->toDateString())
            ->where(fn ($q) => $q->whereNull('brl.id')->orWhere('brl.bank_reconciliation_id', $this->id))
            ->orderBy('j.date')->orderBy('jl.id')->limit($limit)
            ->get(['jl.id', 'j.id as journal_id', 'j.date', 'j.number', 'j.description', 'jl.memo', 'jl.debit', 'jl.credit', 'brl.id as cleared_id']);

        return array_values($rows->map(fn ($r) => [
            'id' => (int) $r->id, 'journal_id' => (int) $r->journal_id, 'date' => substr((string) $r->date, 0, 10), 'number' => (string) $r->number, 'memo' => $r->memo,
            'description' => (string) $r->description, 'amount' => round((float) $r->debit - (float) $r->credit, 2), 'cleared' => $r->cleared_id !== null,
        ])->all());
    }

    /** Tandai atau lepas satu baris jurnal; hanya baris akun ini yang belum dipakai rekonsiliasi lain. */
    public function toggle(int $journalLineId, bool $cleared): void
    {
        DB::transaction(function () use ($journalLineId, $cleared) {
            $this->lockFresh();
            $this->isDraft() || throw new DomainException('Rekonsiliasi ini sudah selesai.');

            if ($cleared) {
                $line = JournalLine::query()->where('account_id', $this->account_id)->whereKey($journalLineId)->whereHas('journal', fn ($q) => $q->whereDate('date', '<=', $this->statement_date->toDateString()))->first()
                    ?? throw new DomainException('Baris jurnal tidak ditemukan untuk akun dan tanggal ini.');
                BankReconciliationLine::query()->where('journal_line_id', $line->id)->exists() && throw new DomainException('Baris jurnal ini sudah masuk rekonsiliasi.');
                $this->lines()->create(['journal_line_id' => $line->id]);
            } else {
                $this->lines()->where('journal_line_id', $journalLineId)->delete();
                $this->statementLines()->where('journal_line_id', $journalLineId)->update(['journal_line_id' => null]);
            }
        });
    }

    /**
     * Cocokkan otomatis baris rekening koran yang belum cocok dengan baris jurnal bernilai sama (tanda sama) dan bertanggal paling dekat
     * dalam 7 hari, lalu tandai baris jurnal itu. Mengembalikan jumlah baris yang cocok.
     */
    public function autoMatch(): int
    {
        return DB::transaction(function () {
            $this->lockFresh();
            $this->isDraft() || throw new DomainException('Rekonsiliasi ini sudah selesai.');

            $free = collect($this->candidates())->where('cleared', false)->values()->all();
            $matched = 0;
            foreach ($this->statementLines()->whereNull('journal_line_id')->get() as $statement) {
                $best = null;
                $bestGap = PHP_INT_MAX;
                foreach ($free as $i => $line) {
                    if (abs($line['amount'] - $statement->amount) >= 0.005) {
                        continue;
                    }
                    $gap = abs($statement->date->diffInDays(CarbonImmutable::parse($line['date']), false));
                    if ($gap <= 7 && $gap < $bestGap) {
                        [$best, $bestGap] = [$i, $gap];
                    }
                }
                if ($best !== null) {
                    $this->lines()->create(['journal_line_id' => $free[$best]['id']]);
                    $statement->update(['journal_line_id' => $free[$best]['id']]);
                    unset($free[$best]);
                    $matched++;
                }
            }

            return $matched;
        });
    }

    public function complete(User $by): void
    {
        DB::transaction(function () use ($by) {
            $this->lockFresh();
            $this->isDraft() || throw new DomainException('Rekonsiliasi ini sudah selesai.');
            abs($this->difference()) < 0.005 || throw new DomainException('Selisih belum nol; tandai baris jurnal yang sudah muncul di rekening koran sampai selisihnya nol.');
            $this->statement_date->gt(Biz::today()) && throw new DomainException('Tanggal rekening koran di masa depan.');
            $this->update(['status' => 'completed', 'completed_at' => now(), 'completed_by' => $by->id]);
        });
    }
}
