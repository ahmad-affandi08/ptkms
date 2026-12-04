<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Jurnal otomatis penggajian: persetujuan (beban, utang gaji, utang PPh 21, piutang kasbon) dan pembayaran, seimbang dan tidak dobel. */
class PayrollLedgerTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    private function employee(array $comp = [], array $attrs = []): Employee
    {
        $employee = Employee::factory()->create(['join_date' => '2024-01-01', 'nik' => '3201010101010001', 'marital_status' => 'TK', 'dependents' => 0, ...$attrs]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0', ...$comp]);

        return $employee;
    }

    private function makeRun(int $year = 2026, int $month = 3): PayrollRun
    {
        return PayrollRun::create(['year' => $year, 'month' => $month, 'title' => "Gaji {$month}/{$year}", 'created_by' => $this->user(Access::SDM)->id, 'pay_date' => "{$year}-{$month}-25"]);
    }

    /** Debit minus kredit per kode akun dari satu jurnal; kunci jurnal "payroll:{id}" atau "payroll-pay:{id}". */
    private function balances(string $key): array
    {
        $journal = Journal::where('source_key', $key)->firstOrFail();
        $out = [];
        foreach ($journal->lines()->with('account')->get() as $line) {
            $out[$line->account->code] = ($out[$line->account->code] ?? 0) + $line->debit - $line->credit;
        }
        $this->assertEqualsWithDelta(0.0, array_sum($out), 0.001, 'jurnal seimbang');

        return $out;
    }

    private function approve(PayrollRun $run): void
    {
        $this->actingAs($this->user(Access::KEUANGAN))->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');
    }

    public function test_approval_posts_a_balanced_journal_that_matches_the_slips(): void
    {
        $this->employee();
        $this->employee(['base_salary' => 7_500_000]);
        $run = PayrollCalculator::calculate($this->makeRun());
        $this->approve($run);

        $journal = Journal::where('source_key', "payroll:{$run->id}")->firstOrFail();
        $this->assertSame('2026-03-31', $journal->date->toDateString());
        $this->assertSame('payroll_run', $journal->source_type);
        $this->assertSame($run->id, $journal->source_id);

        $slips = $run->payslips()->get();
        $employer = $slips->sum(fn ($s) => $s->employerBpjs());
        $employee = $slips->sum(fn ($s) => (float) $s->kes_employee + (float) $s->jht_employee + (float) $s->jp_employee);
        $net = (float) $run->fresh()->total_net;
        $bal = $this->balances("payroll:{$run->id}");

        // Tanpa potongan lain: beban = penghasilan tunai + BPJS perusahaan; utang gaji = bersih + BPJS pegawai + BPJS perusahaan.
        // 10 jt dan 7,5 jt, iuran perusahaan 10,24% (Kesehatan 4, JHT 3,7, JP 2, JKK 0,24, JKM 0,3).
        $this->assertSame(17_500_000.0 + 1_792_000.0, $bal['6000'] + 0.0, 'beban gaji dan BPJS perusahaan');
        $this->assertEqualsWithDelta(-($net + $employee + $employer), $bal['2300'], 0.001);
        $this->assertEqualsWithDelta(-(float) $run->fresh()->total_pph21, $bal['2210'], 0.001);
        $this->assertArrayNotHasKey('1210', $bal);
    }

    public function test_deductions_split_between_expense_and_the_employee_receivable(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false]);
        $run = $this->makeRun();
        $run->adjustments()->create(['employee_id' => $employee->id, 'kind' => 'earning', 'type' => 'bonus', 'label' => 'Bonus', 'amount' => 1_000_000, 'taxable' => true]);
        $run->adjustments()->create(['employee_id' => $employee->id, 'kind' => 'deduction', 'type' => 'kasbon', 'label' => 'Cicilan kasbon', 'amount' => 500_000]);
        $run->adjustments()->create(['employee_id' => $employee->id, 'kind' => 'deduction', 'type' => 'potongan', 'label' => 'Denda', 'amount' => 200_000]);
        $run = PayrollCalculator::calculate($run);
        $this->approve($run);

        $slip = $run->payslips()->firstOrFail();
        $bal = $this->balances("payroll:{$run->id}");

        // Beban = 11 jt - denda 200 rb (kasbon tetap beban gaji; yang dipotong dari gaji menjadi piutang).
        $this->assertSame(10_800_000.0, $bal['6000'] + 0.0);
        $this->assertSame(-500_000.0, $bal['1210'] + 0.0, 'kasbon dikredit ke piutang karyawan');
        $this->assertEqualsWithDelta(-(float) $slip->net_pay, $bal['2300'], 0.001);
        $this->assertEqualsWithDelta(-(float) $slip->pph21, $bal['2210'], 0.001);
    }

    public function test_a_tax_refund_is_a_debit_to_the_tax_payable_and_the_journal_still_balances(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false]);
        // Dipotong jauh melebihi pajak setahun: Desember mengembalikan kelebihannya.
        Opening::create(['employee_id' => $employee->id, 'year' => 2026, 'months' => 11, 'gross' => 110_000_000, 'deductions' => 0, 'pph21' => 30_000_000]);
        $run = PayrollCalculator::calculate($this->makeRun(2026, 12));
        $slip = $run->payslips()->firstOrFail();
        $this->assertLessThan(0, (float) $slip->pph21);
        $this->approve($run);

        $bal = $this->balances("payroll:{$run->id}");
        $this->assertGreaterThan(0, $bal['2210']);
        $this->assertEqualsWithDelta(-(float) $slip->pph21, $bal['2210'], 0.001);
        $this->assertSame('2026-12-31', Journal::where('source_key', "payroll:{$run->id}")->firstOrFail()->date->toDateString());
    }

    public function test_net_pay_rounding_down_is_kept_out_of_the_expense_and_the_journal_balances(): void
    {
        Setting::put([...Setting::get('payroll'), 'net_round' => 1000], 'payroll');
        $this->employee(['bpjs_kes' => true, 'bpjs_jht' => true, 'bpjs_jp' => true]);
        $run = PayrollCalculator::calculate($this->makeRun());
        $slip = $run->payslips()->firstOrFail();
        $this->assertSame(0.0, fmod((float) $slip->net_pay, 1000.0));
        $this->approve($run);

        $bal = $this->balances("payroll:{$run->id}");
        $this->assertEqualsWithDelta(-((float) $slip->net_pay + (float) $slip->kes_employee + (float) $slip->jht_employee + (float) $slip->jp_employee + $slip->employerBpjs()), $bal['2300'], 0.001);
    }

    public function test_ledger_calls_are_idempotent(): void
    {
        $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun());
        $this->approve($run);

        $this->assertNull(Ledger::payroll($run->refresh()), 'tidak dobel');
        $this->assertSame(1, Journal::where('source_key', "payroll:{$run->id}")->count());

        $run->update(['pay_date' => '2026-03-28']);
        $this->assertNotNull(Ledger::payrollPayment($run));
        $this->assertNull(Ledger::payrollPayment($run));
        $this->assertSame(1, Journal::where('source_key', "payroll-pay:{$run->id}")->count());
    }

    public function test_payment_posts_a_second_journal_on_the_pay_date(): void
    {
        $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun());
        $this->approve($run);
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-28'])->assertSessionHas('success');

        $journal = Journal::where('source_key', "payroll-pay:{$run->id}")->firstOrFail();
        $this->assertSame('2026-03-28', $journal->date->toDateString());
        $net = (float) $run->fresh()->total_net;
        $this->assertEqualsWithDelta($net, $this->balances("payroll-pay:{$run->id}")['2300'], 0.001);
        $this->assertEqualsWithDelta(-$net, $this->balances("payroll-pay:{$run->id}")['1100'], 0.001);
        $this->assertSame(2, Journal::count());
    }

    public function test_a_closed_accounting_period_refuses_approval_and_payment_without_changing_the_run(): void
    {
        $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun());
        Setting::put([...Setting::get('accounting'), 'locked_until' => '2026-03-31'], 'accounting');

        $this->actingAs($this->user(Access::KEUANGAN))->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah ditutup'));
        $this->assertSame('calculated', $run->fresh()->status);
        $this->assertNull($run->fresh()->approved_at);
        $this->assertSame(0, Journal::count());

        Setting::put([...Setting::get('accounting'), 'locked_until' => '2026-02-28'], 'accounting');
        $this->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');
        Setting::put([...Setting::get('accounting'), 'locked_until' => '2026-03-28'], 'accounting');
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-28'])->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah ditutup'));
        $this->assertSame('approved', $run->fresh()->status);
        $this->assertSame(1, Journal::count());
    }

    public function test_runs_before_the_accounting_start_date_are_skipped_and_backfill_picks_up_the_rest(): void
    {
        $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun());
        Setting::put([...Setting::get('accounting'), 'start_date' => '2026-04-01'], 'accounting');
        $this->approve($run);
        $this->assertSame(0, Journal::count(), 'sebelum tanggal mulai: tidak dijurnalkan');
        $this->assertSame([], Ledger::pending());

        Setting::put([...Setting::get('accounting'), 'start_date' => '2026-03-01'], 'accounting');
        $this->assertSame(['Penggajian' => 1], array_map('count', Ledger::pending()));
        $this->assertSame(['Penggajian' => 1], Ledger::backfill());
        $this->assertSame([], Ledger::backfill());
        $this->assertSame(1, Journal::where('source_key', "payroll:{$run->id}")->count());
    }
}
