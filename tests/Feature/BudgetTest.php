<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Budget;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\BudgetReport;
use App\Domain\Accounting\Support\Chart;
use App\Models\User;
use App\Support\Access;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Anggaran tahunan per akun dan laporan realisasi dari buku besar. */
class BudgetTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
        $this->travelTo(CarbonImmutable::parse('2026-06-15 10:00:00', 'Asia/Jakarta'));
    }

    private function acc(string $code): Account
    {
        return Account::where('code', $code)->firstOrFail();
    }

    private function manager(): User
    {
        return User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]);
    }

    private function book(string $date, string $revenueOrExpense, float $amount): void
    {
        $account = $this->acc($revenueOrExpense);
        $income = $account->type === 'revenue';
        Journal::record(CarbonImmutable::parse($date), "Uji {$revenueOrExpense}", [
            ['account' => $this->acc('1100'), 'debit' => $income ? $amount : 0, 'credit' => $income ? 0 : $amount],
            ['account' => $account, 'debit' => $income ? 0 : $amount, 'credit' => $income ? $amount : 0],
        ], ['kind' => 'manual']);
    }

    public function test_the_report_compares_budget_months_with_the_ledger_and_signs_the_variance_by_account_type(): void
    {
        $budget = Budget::create(['year' => 2026, 'name' => 'Anggaran 2026']);
        $budget->replaceLines([
            ['account_id' => $this->acc('4000')->id, 'months' => array_fill(0, 12, 10000000)],         // pendapatan 10 jt per bulan
            ['account_id' => $this->acc('6100')->id, 'months' => [2000000, 2000000, 2000000, ...array_fill(0, 9, 0)]],
        ]);
        $this->book('2026-01-10', '4000', 12000000);
        $this->book('2026-02-10', '4000', 9000000);
        $this->book('2026-03-10', '4000', 50000000); // di luar rentang Jan-Feb
        $this->book('2026-01-20', '6100', 3000000);
        $this->book('2025-12-31', '6100', 999000);   // tahun lain: tidak dihitung

        $report = BudgetReport::build($budget, 1, 2);
        [$revenue, , $expense] = $report['groups'];

        $this->assertSame([20000000.0, 21000000.0, 1000000.0], [$revenue['budget'], $revenue['actual'], $revenue['variance']], 'pendapatan di atas anggaran = menguntungkan');
        $this->assertSame([4000000.0, 3000000.0, 1000000.0], [$expense['budget'], $expense['actual'], $expense['variance']], 'biaya di bawah anggaran = menguntungkan');
        $this->assertSame(105.0, $revenue['rows'][0]['used_pct']);
        $this->assertSame([16000000.0, 18000000.0, 2000000.0], [$report['net']['budget'], $report['net']['actual'], $report['net']['variance']]);

        // Akun yang punya transaksi tanpa anggaran tetap tampil, dengan % terpakai kosong.
        $this->book('2026-02-15', '6200', 500000);
        $row = collect(BudgetReport::build($budget, 1, 2)['groups'][2]['rows'])->firstWhere('code', '6200');
        $this->assertSame([0.0, 500000.0, -500000.0, null], [$row['budget'], $row['actual'], $row['variance'], $row['used_pct']]);
    }

    public function test_budgets_are_created_copied_saved_and_validated_through_the_screens(): void
    {
        $this->actingAs($this->manager());
        $revenue = $this->acc('4000');
        $rent = $this->acc('6100');

        $this->post('/admin/budgets', ['year' => 2026, 'name' => 'Anggaran 2026'])->assertSessionHasNoErrors();
        $budget = Budget::sole();
        $this->post('/admin/budgets', ['year' => 2026, 'name' => 'Dobel'])->assertSessionHasErrors('year');

        $rows = [
            ['account_id' => $revenue->id, 'months' => array_fill(0, 12, 5000000)],
            ['account_id' => $rent->id, 'months' => array_fill(0, 12, 1000000)],
        ];
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'Anggaran 2026 v2', 'rows' => $rows])->assertSessionHasNoErrors();
        $this->assertSame([24, 'Anggaran 2026 v2'], [$budget->lines()->count(), $budget->fresh()->name]);

        // Validasi: hanya akun pendapatan/HPP/beban, 12 bulan, tanpa akun ganda, tanpa angka negatif.
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'x', 'rows' => [['account_id' => $this->acc('1100')->id, 'months' => array_fill(0, 12, 1)]]])->assertSessionHasErrors('rows.0.account_id');
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'x', 'rows' => [['account_id' => $rent->id, 'months' => [1, 2]]]])->assertSessionHasErrors('rows.0.months');
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'x', 'rows' => [['account_id' => $rent->id, 'months' => array_fill(0, 12, -5)]]])->assertSessionHasErrors('rows.0.months.0');
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'x', 'rows' => [['account_id' => $rent->id, 'months' => array_fill(0, 12, 1)], ['account_id' => $rent->id, 'months' => array_fill(0, 12, 1)]]])->assertSessionHasErrors();
        $this->assertSame(24, $budget->lines()->count(), 'permintaan yang gagal tidak mengubah apa pun');

        // Baris yang semua bulannya nol tidak disimpan, dan menyalin dari anggaran lain membawa angkanya.
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'Anggaran 2026 v2', 'rows' => [$rows[0], ['account_id' => $rent->id, 'months' => array_fill(0, 12, 0)]]])->assertSessionHasNoErrors();
        $this->assertSame(12, $budget->lines()->count());
        $this->post('/admin/budgets', ['year' => 2027, 'name' => 'Anggaran 2027', 'copy_from' => $budget->id])->assertSessionHasNoErrors();
        $this->assertSame(12, Budget::where('year', 2027)->sole()->lines()->count());

        $this->get("/admin/budgets/{$budget->id}")->assertInertia(fn (Assert $p) => $p->where('can_manage', true)->has('rows', 1)->where('rows.0.months.0', 5000000));
        $this->get('/admin/budgets')->assertInertia(fn (Assert $p) => $p->has('budgets', 2)->where('budgets.1.revenue', 60000000));
        $this->delete("/admin/budgets/{$budget->id}")->assertRedirect('/admin/budgets');
        $this->assertSame(0, Budget::where('year', 2026)->count());
    }

    public function test_the_report_screen_defaults_to_the_current_year_and_exports_csv(): void
    {
        $budget = Budget::create(['year' => 2026, 'name' => 'Anggaran 2026']);
        $budget->replaceLines([['account_id' => $this->acc('4000')->id, 'months' => array_fill(0, 12, 10000000)]]);
        $this->book('2026-03-10', '4000', 7000000);
        $this->actingAs($this->manager());

        $this->get('/admin/budget-report')->assertInertia(fn (Assert $p) => $p->where('year', '2026')->where('from', 1)->where('to', 6)->where('report.groups.0.budget', 60000000)->where('report.groups.0.actual', 7000000));
        $this->get('/admin/budget-report?year=2026&from=3&to=3')->assertInertia(fn (Assert $p) => $p->where('report.groups.0.budget', 10000000)->where('report.groups.0.actual', 7000000));
        $this->get('/admin/budget-report?from=99&to=0')->assertInertia(fn (Assert $p) => $p->where('from', 1)->where('to', 6));

        $csv = $this->get('/admin/budget-report.csv?year=2026&from=3&to=3')->assertOk()->streamedContent();
        $this->assertStringContainsString('REALISASI ANGGARAN', $csv);
        $this->assertStringContainsString('Penjualan', $csv);
        $this->get('/admin/budget-report.csv?year=1999')->assertOk(); // tahun yang tidak ada jatuh ke anggaran yang ada
    }

    public function test_viewers_can_read_but_only_budget_managers_can_change(): void
    {
        $budget = Budget::create(['year' => 2026, 'name' => 'Anggaran 2026']);
        $this->actingAs(User::factory()->withRole('', 'akuntansi.lihat')->create(['is_active' => true]));

        $this->get('/admin/budgets')->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_manage', false));
        $this->get("/admin/budgets/{$budget->id}")->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_manage', false));
        $this->get('/admin/budget-report')->assertOk();
        $this->post('/admin/budgets', ['year' => 2027, 'name' => 'x'])->assertForbidden();
        $this->put("/admin/budgets/{$budget->id}", ['name' => 'x', 'rows' => []])->assertForbidden();
        $this->delete("/admin/budgets/{$budget->id}")->assertForbidden();

        $this->actingAs(User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]));
        $this->get('/admin/budgets')->assertForbidden();
    }
}
