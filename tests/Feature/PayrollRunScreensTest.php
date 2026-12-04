<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Journal;
use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar Periode Gaji lewat HTTP: buat, hitung, penyesuaian, persetujuan (pembuat tidak boleh menyetujui), pembayaran, dan hapus. */
class PayrollRunScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // halaman baru belum ada di manifest build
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

    private function makeRun(User $creator, int $year = 2026, int $month = 3): PayrollRun
    {
        return PayrollRun::create(['year' => $year, 'month' => $month, 'title' => "Gaji {$month}/{$year}", 'created_by' => $creator->id, 'pay_date' => "{$year}-{$month}-25"]);
    }

    public function test_the_run_screens_open_for_those_who_may_view_and_not_for_ordinary_employees(): void
    {
        $sdm = $this->user(Access::SDM);
        $this->employee();
        $run = $this->makeRun($sdm);

        $this->actingAs($sdm)->get('/admin/payroll-runs')->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/payroll/runs/index')->where('table.meta.total', 1)->where('urls.store', fn ($u) => is_string($u) && $u !== ''));
        $this->get("/admin/payroll-runs/{$run->id}")->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('admin/payroll/runs/show')->where('run.status', 'draft')->where('can.calculate', true)->where('can.approve', false)->where('can.pay', false)
                ->where('adjustmentOptions.employees.0.label', fn ($l) => is_string($l)));

        $keuangan = $this->user(Access::KEUANGAN);
        $this->actingAs($keuangan)->get('/admin/payroll-runs')->assertOk()->assertInertia(fn (Assert $page) => $page->where('urls.store', null));

        $this->actingAs($this->user(Access::KARYAWAN))->get('/admin/payroll-runs')->assertForbidden();
        $this->get("/admin/payroll-runs/{$run->id}")->assertForbidden();
        $this->post('/admin/payroll-runs', ['year' => 2026, 'month' => 4])->assertForbidden();
    }

    public function test_a_run_is_created_with_defaults_and_a_duplicate_month_is_refused(): void
    {
        $sdm = $this->user(Access::SDM);
        $this->actingAs($sdm)->post('/admin/payroll-runs', ['year' => 2026, 'month' => 2])->assertSessionHasNoErrors();

        $run = PayrollRun::firstOrFail();
        $this->assertSame('Gaji Februari 2026', $run->title);
        $this->assertSame('2026-02-25', $run->pay_date->toDateString());
        $this->assertSame($sdm->id, $run->created_by);
        $this->assertSame('draft', $run->status);

        $this->post('/admin/payroll-runs', ['year' => 2026, 'month' => 2, 'title' => 'Lagi'])->assertSessionHasErrors(['month' => 'Periode Februari 2026 sudah ada.']);
        $this->post('/admin/payroll-runs', ['year' => 2026, 'month' => 13])->assertSessionHasErrors('month');
        $this->assertSame(1, PayrollRun::count());
    }

    public function test_calculating_fills_the_slips_and_the_screen_lists_them(): void
    {
        $sdm = $this->user(Access::SDM);
        $employee = $this->employee();
        $run = $this->makeRun($sdm);

        $this->actingAs($sdm)->post("/admin/payroll-runs/{$run->id}/calculate")->assertSessionHas('success');

        $run->refresh();
        $this->assertSame('calculated', $run->status);
        $this->get("/admin/payroll-runs/{$run->id}")->assertInertia(fn (Assert $page) => $page->where('run.employee_count', 1)->where('slips.0.employee', $employee->full_name)
            ->where('slips.0.net_pay', fn ($v) => (float) $v === (float) $run->total_net)->where('totals.net_pay', fn ($v) => (float) $v === (float) $run->total_net)
            ->where('slips.0.url', fn ($u) => str_contains($u, '/payslips/')));
    }

    public function test_an_adjustment_makes_the_slips_stale_so_approval_waits_for_a_recalculation(): void
    {
        $sdm = $this->user(Access::SDM);
        $keuangan = $this->user(Access::KEUANGAN);
        $employee = $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun($sdm));
        $this->assertSame('calculated', $run->status);

        $this->actingAs($sdm)->post("/admin/payroll-runs/{$run->id}/adjustments", ['employee_id' => $employee->id, 'kind' => 'earning', 'type' => 'bonus', 'label' => 'Bonus target', 'amount' => 2_000_000, 'taxable' => true])
            ->assertSessionHas('success', fn ($m) => str_contains($m, 'Hitung ulang'));
        $this->assertSame('draft', $run->fresh()->status);

        $this->actingAs($keuangan)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error');
        $this->assertSame('draft', $run->fresh()->status);

        $this->actingAs($sdm)->post("/admin/payroll-runs/{$run->id}/calculate");
        $this->assertSame(12_000_000.0, (float) $run->payslips()->firstOrFail()->gross_cash);
        $this->actingAs($keuangan)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');
        $this->assertSame('approved', $run->fresh()->status);
    }

    public function test_changed_compensation_after_calculating_demands_a_recalculation(): void
    {
        $keuangan = $this->user(Access::KEUANGAN);
        $employee = $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun($this->user(Access::SDM)));

        $this->travel(5)->minutes();
        $employee->compensation->update(['base_salary' => 15_000_000]);

        $this->actingAs($keuangan)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error', fn ($m) => str_contains($m, 'Hitung ulang'));
        $this->assertSame('calculated', $run->fresh()->status);
        $this->assertSame(0, Journal::count());

        $this->actingAs($this->user(Access::SDM))->post("/admin/payroll-runs/{$run->id}/calculate");
        $this->actingAs($keuangan)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');
    }

    public function test_adjustments_validate_the_employee_the_amount_and_the_period_state(): void
    {
        $sdm = $this->user(Access::SDM);
        $employee = $this->employee();
        $outsider = Employee::factory()->create(); // tidak punya data gaji
        $run = $this->makeRun($sdm);
        $this->actingAs($sdm);
        $base = ['kind' => 'deduction', 'type' => 'kasbon', 'label' => 'Kasbon', 'amount' => 500_000];

        $this->post("/admin/payroll-runs/{$run->id}/adjustments", [...$base, 'employee_id' => $outsider->id])->assertSessionHasErrors('employee_id');
        $this->post("/admin/payroll-runs/{$run->id}/adjustments", [...$base, 'employee_id' => $employee->id, 'amount' => 0])->assertSessionHasErrors('amount');
        $this->post("/admin/payroll-runs/{$run->id}/adjustments", [...$base, 'employee_id' => $employee->id, 'type' => 'bonus'])->assertSessionHasErrors('type');
        $this->assertSame(0, PayrollAdjustment::count());

        $this->post("/admin/payroll-runs/{$run->id}/adjustments", [...$base, 'employee_id' => $employee->id, 'taxable' => true])->assertSessionHas('success');
        $adjustment = PayrollAdjustment::firstOrFail();
        $this->assertFalse($adjustment->taxable, 'potongan tidak pernah kena pajak');
        $this->assertSame($sdm->id, $adjustment->created_by);

        $this->delete("/admin/payroll-runs/{$run->id}/adjustments/{$adjustment->id}")->assertSessionHas('success');
        $this->assertSame(0, PayrollAdjustment::count());

        $run->update(['status' => 'approved']);
        $this->post("/admin/payroll-runs/{$run->id}/adjustments", [...$base, 'employee_id' => $employee->id])->assertSessionHas('error');
        $this->assertSame(0, PayrollAdjustment::count());
    }

    public function test_the_creator_cannot_approve_their_own_run_but_another_approver_can(): void
    {
        $this->employee();
        $director = $this->user(Access::DIREKTUR);
        $run = PayrollCalculator::calculate($this->makeRun($director));

        $this->actingAs($director)->get("/admin/payroll-runs/{$run->id}")->assertInertia(fn (Assert $page) => $page->where('can.approve', false)->where('can.approve_note', fn ($n) => str_contains($n, 'membuat periode')));
        $this->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error', fn ($m) => str_contains($m, 'tidak bisa menyetujuinya'));
        $this->assertSame('calculated', $run->fresh()->status);

        $finance = $this->user(Access::KEUANGAN);
        $this->actingAs($finance)->get("/admin/payroll-runs/{$run->id}")->assertInertia(fn (Assert $page) => $page->where('can.approve', true));
        $this->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');
        $run->refresh();
        $this->assertSame($finance->id, $run->approved_by);
        $this->assertNotNull($run->approved_at);
    }

    public function test_hr_cannot_approve_or_pay_and_only_a_calculated_run_can_be_approved(): void
    {
        $this->employee();
        $sdm = $this->user(Access::SDM);
        $run = PayrollCalculator::calculate($this->makeRun($sdm));

        $this->actingAs($sdm)->post("/admin/payroll-runs/{$run->id}/approve")->assertForbidden();
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-28'])->assertForbidden();
        $this->get("/admin/payroll-runs/{$run->id}/bank.csv")->assertForbidden();

        $draft = $this->makeRun($sdm, 2026, 4);
        $this->actingAs($this->user(Access::KEUANGAN))->post("/admin/payroll-runs/{$draft->id}/approve")->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah dihitung'));
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-28'])->assertSessionHas('error', fn ($m) => str_contains($m, 'sudah disetujui'));
    }

    public function test_a_december_run_without_history_is_blocked_with_the_reason(): void
    {
        $employee = $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun($this->user(Access::SDM), 2026, 12));
        $finance = $this->user(Access::KEUANGAN);

        $this->actingAs($finance)->get("/admin/payroll-runs/{$run->id}")->assertInertia(fn (Assert $page) => $page->where('slips.0.blocker', 'saldo_awal')->where('can.approve', false)
            ->where('can.approve_note', fn ($n) => str_contains($n, '1 slip')));
        $this->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error', fn ($m) => str_contains($m, '1 slip') && str_contains($m, $employee->full_name) && str_contains($m, 'Saldo awal'));
        $this->assertSame('calculated', $run->fresh()->status);
        $this->assertSame(0, Journal::count());
    }

    public function test_approval_locks_the_run_and_payment_closes_it(): void
    {
        $this->employee();
        $sdm = $this->user(Access::SDM);
        $finance = $this->user(Access::KEUANGAN);
        $run = PayrollCalculator::calculate($this->makeRun($sdm));
        $this->actingAs($finance)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('success');

        $this->actingAs($sdm)->post("/admin/payroll-runs/{$run->id}/calculate")->assertSessionHas('error');
        $this->delete("/admin/payroll-runs/{$run->id}")->assertSessionHas('error');
        $this->post("/admin/payroll-runs/{$run->id}/thr", ['reference' => '2026-03-20'])->assertSessionHas('error');
        $this->assertSame(1, PayrollRun::count());
        $this->actingAs($finance)->post("/admin/payroll-runs/{$run->id}/approve")->assertSessionHas('error');

        $this->get("/admin/payroll-runs/{$run->id}")->assertInertia(fn (Assert $page) => $page->where('can.calculate', false)->where('can.delete', false)->where('can.pay', true)->where('can.bank_csv', true));
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-02-28'])->assertSessionHasErrors('pay_date');
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-28'])->assertSessionHas('success');

        $run->refresh();
        $this->assertSame('paid', $run->status);
        $this->assertSame('2026-03-28', $run->pay_date->toDateString());
        $this->assertSame($finance->id, $run->paid_by);
        $this->post("/admin/payroll-runs/{$run->id}/pay", ['pay_date' => '2026-03-29'])->assertSessionHas('error');
        $this->assertSame(2, Journal::count());
    }

    public function test_thr_is_filled_from_the_holiday_date_and_a_draft_run_can_be_deleted(): void
    {
        $sdm = $this->user(Access::SDM);
        $this->employee();
        $run = PayrollCalculator::calculate($this->makeRun($sdm));
        $this->actingAs($sdm);

        $this->post("/admin/payroll-runs/{$run->id}/thr", [])->assertSessionHasErrors('reference');
        $this->post("/admin/payroll-runs/{$run->id}/thr", ['reference' => '2026-03-20'])->assertSessionHas('success', fn ($m) => str_contains($m, '1 karyawan'));
        $this->assertSame(1, $run->adjustments()->where('type', 'thr')->count());
        $this->assertSame('2026-03-20', $run->fresh()->thr_reference->toDateString());
        $this->assertSame('draft', $run->fresh()->status, 'THR membuat slip basi');

        $this->delete("/admin/payroll-runs/{$run->id}")->assertRedirect('/admin/payroll-runs');
        $this->assertSame(0, PayrollRun::count());
        $this->assertSame(0, $run->payslips()->count());
    }
}
