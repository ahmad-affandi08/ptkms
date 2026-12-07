<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\BankReconciliation;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Models\JournalLine;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\StatementCsv;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Rekonsiliasi bank: penandaan baris, saldo terekonsiliasi, impor mutasi, pencocokan otomatis, dan penyelesaian. */
class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private Account $bank;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
        $this->travelTo(CarbonImmutable::parse('2027-01-10 10:00:00', 'Asia/Jakarta'));
        $this->bank = Account::where('code', '1100')->firstOrFail();
    }

    private function manager(): User
    {
        return User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]);
    }

    /** Satu jurnal: uang masuk (debit bank) bila positif, uang keluar (kredit bank) bila negatif. */
    private function entry(string $date, float $amount, string $memo): JournalLine
    {
        $other = Account::where('code', $amount > 0 ? '4900' : '6500')->firstOrFail();
        $journal = Journal::record(CarbonImmutable::parse($date), $memo, [
            ['account' => $this->bank, 'debit' => max($amount, 0), 'credit' => max(-$amount, 0), 'memo' => $memo],
            ['account' => $other, 'debit' => max(-$amount, 0), 'credit' => max($amount, 0)],
        ], ['kind' => 'manual']);

        return $journal->lines()->where('account_id', $this->bank->id)->firstOrFail();
    }

    public function test_cleared_lines_make_the_reconciled_balance_and_it_completes_only_at_zero_difference(): void
    {
        $in = $this->entry('2026-11-05', 10000000, 'Modal');
        $out = $this->entry('2026-11-10', -1500000, 'Sewa');
        $cheque = $this->entry('2026-11-20', 3000000, 'Setoran cek');
        $this->entry('2026-12-02', -200000, 'Biaya bank'); // setelah tanggal rekening koran

        $user = $this->manager();
        $this->actingAs($user);
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 8500000, 'opening_balance' => 0])->assertSessionHasNoErrors();
        $rec = BankReconciliation::sole();

        $this->assertCount(3, $rec->candidates());
        $this->assertSame(8500000.0, $rec->difference(), 'belum ada baris yang ditandai');

        try {
            $rec->complete($user);
            $this->fail('Selisih belum nol seharusnya menolak penyelesaian.');
        } catch (DomainException) {
            $this->assertSame('draft', $rec->fresh()->status);
        }

        $rec->toggle($in->id, true);
        $rec->toggle($out->id, true);
        $this->assertSame([8500000.0, 0.0], [$rec->reconciledBalance(), $rec->difference()]);
        $rec->complete($user);
        $this->assertSame('completed', $rec->fresh()->status);
        $this->assertSame([$cheque->id], collect($rec->candidates())->where('cleared', false)->pluck('id')->all(), 'cek yang belum cair tetap terbuka');
    }

    public function test_the_next_reconciliation_continues_from_the_last_balance_and_matches_an_imported_statement(): void
    {
        $in = $this->entry('2026-11-05', 10000000, 'Modal');
        $out = $this->entry('2026-11-10', -1500000, 'Sewa');
        $this->entry('2026-11-20', 3000000, 'Setoran cek');
        $this->entry('2026-12-02', -200000, 'Biaya bank');
        $user = $this->manager();
        $this->actingAs($user);

        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 8500000])->assertSessionHasNoErrors();
        $first = BankReconciliation::sole();
        $first->toggle($in->id, true);
        $first->toggle($out->id, true);
        $first->complete($user);

        // Tanggal harus setelah rekonsiliasi terakhir, dan hanya satu rekonsiliasi berjalan per akun.
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 1])->assertSessionHas('error');
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2026-12-31', 'statement_balance' => 11300000, 'opening_balance' => 999])->assertSessionHasNoErrors();
        $second = BankReconciliation::where('status', 'draft')->sole();
        $this->assertSame(8500000.0, $second->opening_balance, 'saldo awal diambil dari rekonsiliasi terakhir, bukan dari isian');
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2027-01-05', 'statement_balance' => 1])->assertSessionHas('error');

        $csv = "Tanggal;Keterangan;Debit;Kredit\n22/11/2026;Setoran cek;;3.000.000,00\n03/12/2026;Biaya admin;200.000,00;\n05/12/2026;Tanpa catatan;50.000,00;\n";
        $this->post("/admin/bank-reconciliations/{$second->id}/import", ['file' => UploadedFile::fake()->createWithContent('mutasi.csv', $csv)])->assertSessionHas('success');

        $this->assertSame(3, $second->statementLines()->count());
        $this->assertSame(2, $second->statementLines()->whereNotNull('journal_line_id')->count());
        $this->assertSame(2, $second->lines()->count());
        $this->assertSame(0.0, $second->fresh()->difference(), '8,5 jt + 3 jt − 0,2 jt = 11,3 jt');

        $this->get("/admin/bank-reconciliations/{$second->id}")->assertInertia(fn (Assert $p) => $p
            ->where('reconciliation.difference', 0)->where('can_manage', true)->has('statement', 3)->has('lines', 2));

        // Impor ulang menggantikan mutasi dan hasil pencocokan sebelumnya tanpa menggandakan baris.
        $this->post("/admin/bank-reconciliations/{$second->id}/import", ['file' => UploadedFile::fake()->createWithContent('mutasi.csv', $csv)])->assertSessionHas('success');
        $this->assertSame([3, 2], [$second->statementLines()->count(), $second->lines()->count()]);

        $this->post("/admin/bank-reconciliations/{$second->id}/complete")->assertSessionHas('success');
        $this->assertSame('completed', $second->fresh()->status);
        $this->post("/admin/bank-reconciliations/{$second->id}/toggle", ['journal_line_id' => $in->id, 'cleared' => true])->assertSessionHas('error');
        $this->delete("/admin/bank-reconciliations/{$second->id}")->assertSessionHas('error');
    }

    public function test_a_line_cannot_join_two_reconciliations_and_only_this_accounts_lines_count(): void
    {
        $line = $this->entry('2026-11-05', 1000000, 'Modal');
        $cashLine = JournalLine::where('journal_id', $line->journal_id)->where('account_id', '!=', $this->bank->id)->firstOrFail();
        $user = $this->manager();
        $this->actingAs($user);
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 1000000])->assertSessionHasNoErrors();
        $rec = BankReconciliation::sole();

        $this->post("/admin/bank-reconciliations/{$rec->id}/toggle", ['journal_line_id' => $cashLine->id, 'cleared' => true])->assertSessionHas('error');
        $rec->toggle($line->id, true);
        $rec->complete($user);

        // Akun yang bukan bank tidak bisa direkonsiliasi.
        $this->post('/admin/bank-reconciliations', ['account_id' => Account::where('code', '4900')->value('id'), 'statement_date' => '2026-12-31', 'statement_balance' => 0])->assertSessionHasErrors('account_id');
    }

    public function test_statement_csv_reads_indonesian_and_international_formats(): void
    {
        $write = function (string $content) {
            $path = tempnam(sys_get_temp_dir(), 'stmt');
            file_put_contents($path, $content);

            return $path;
        };

        $signed = StatementCsv::parse($write("\xEF\xBB\xBFTanggal,Keterangan,Jumlah\n2026-12-01,\"Transfer, masuk\",\"1,250,000.50\"\n2026-12-02,Biaya,-25000\n2026-12-03,Nol,0\n"));
        $this->assertSame([['date' => '2026-12-01', 'description' => 'Transfer, masuk', 'amount' => 1250000.5], ['date' => '2026-12-02', 'description' => 'Biaya', 'amount' => -25000.0]], $signed);

        $dc = StatementCsv::parse($write("Tgl;Uraian;Debit;Kredit\n31/12/2026;Setor;;1.500.000,75\n30-12-2026;Tarik;2.000.000;\n"));
        $this->assertSame([1500000.75, -2000000.0], array_column($dc, 'amount'));

        foreach (["Keterangan;Jumlah\nx;1000\n", "Tanggal;Jumlah\n2026-13-45;1000\n", "Tanggal;Jumlah\n2026-12-01;abc\n", "Tanggal;Keterangan\n2026-12-01;x\n", ''] as $bad) {
            try {
                StatementCsv::parse($write($bad));
                $this->fail('Berkas seharusnya ditolak: '.$bad);
            } catch (DomainException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_viewers_can_look_but_not_change_a_reconciliation(): void
    {
        $this->entry('2026-11-05', 1000000, 'Modal');
        $rec = BankReconciliation::create(['account_id' => $this->bank->id, 'statement_date' => '2026-11-30', 'statement_balance' => 1000000]);

        $this->actingAs(User::factory()->withRole('', 'akuntansi.lihat')->create(['is_active' => true]));
        $this->get('/admin/bank-reconciliations')->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_manage', false));
        $this->get("/admin/bank-reconciliations/{$rec->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_manage', false));
        $this->post('/admin/bank-reconciliations', ['account_id' => $this->bank->id])->assertForbidden();
        $this->post("/admin/bank-reconciliations/{$rec->id}/complete")->assertForbidden();

        $this->actingAs(User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]));
        $this->get('/admin/bank-reconciliations')->assertForbidden();
    }
}
