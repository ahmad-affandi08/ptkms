<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\LoanSkip;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Pinjaman karyawan: pengajuan bertabrakan dengan batas, persetujuan, voucher pencairan, lalu cicilan dipotong otomatis dari slip sampai lunas. */
class EmployeeLoanTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(HrServiceProvider::class);
        $this->withoutVite();
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        Chart::ensure();
        Carbon::setTestNow('2026-03-10 10:00:00');
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role, array $attributes = [], bool $paid = false): Employee
    {
        $user = $this->user($role);
        $employee = Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, 'join_date' => '2024-01-01', 'nik' => '3201010101010001', 'marital_status' => 'TK', 'dependents' => 0, ...$attributes]);
        $paid && Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0', 'bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false]);

        return $employee;
    }

    private function file(Employee $e, int $amount = 5_000_000, int $months = 3): EmployeeLoan
    {
        $this->actingAs($e->user)->post(route('admin.mobile.ajuan.loan.store'), ['amount' => number_format($amount, 0, ',', '.'), 'installments' => $months, 'reason' => 'Biaya sekolah anak'])->assertSessionHasNoErrors();

        return EmployeeLoan::latest('id')->firstOrFail();
    }

    private function makeRun(int $month): PayrollRun
    {
        return PayrollRun::create(['year' => 2026, 'month' => $month, 'title' => "Gaji $month/2026", 'created_by' => $this->user(Access::SDM)->id, 'pay_date' => "2026-$month-25"]);
    }

    private function payAndApprove(PayrollRun $run): void
    {
        $run = PayrollCalculator::calculate($run);
        $this->actingAs($this->user(Access::KEUANGAN))->post(route('admin.payroll.runs.approve', $run))->assertSessionHas('success');
    }

    public function test_the_amount_is_capped_by_wage_and_only_one_loan_runs_at_a_time(): void
    {
        $me = $this->staff(Access::KARYAWAN, paid: true);
        $url = route('admin.mobile.ajuan.loan.store');
        $this->actingAs($me->user);

        $this->post($url, ['amount' => '30.000.001', 'installments' => 3, 'reason' => 'x'])->assertSessionHasErrors('amount'); // lebih dari 3x upah tetap
        $this->post($url, ['amount' => '50.000', 'installments' => 3, 'reason' => 'x'])->assertSessionHasErrors('amount');
        $this->post($url, ['amount' => '5.000.000', 'installments' => 13, 'reason' => 'x'])->assertSessionHasErrors('installments');
        $this->assertSame(0, EmployeeLoan::count());

        $loan = $this->file($me);
        $this->assertSame(1_666_667.0, $loan->monthly);
        $this->assertStringContainsString('/PJ/', $loan->number);
        $this->post($url, ['amount' => '1.000.000', 'installments' => 2, 'reason' => 'lagi'])->assertSessionHas('error');
        $this->assertSame(1, EmployeeLoan::count());

        $unpaid = $this->staff(Access::KARYAWAN);
        $this->actingAs($unpaid->user)->post($url, ['amount' => '1.000.000', 'installments' => 2, 'reason' => 'x'])->assertSessionHasErrors('amount');
    }

    public function test_installments_are_deducted_automatically_until_the_loan_is_paid_off(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $finance = $this->staff(Access::KEUANGAN);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id], paid: true);
        $loan = $this->file($me);

        // Belum disetujui, belum dicairkan: tidak ada potongan.
        $march = $this->makeRun(3);
        $this->assertSame(0, PayrollCalculator::calculate($march)->adjustments()->count());

        $this->actingAs($boss->user)->post(route('admin.mobile.persetujuan.approve', ['loan', $loan->id]))->assertSessionHas('success');
        $loan->refresh();
        $this->assertSame([2026, 4], [$loan->start_year, $loan->start_month]);

        $this->actingAs($finance->user)->post(route('admin.hr.employee-loans.voucher', $loan))->assertRedirect();
        $this->post(route('admin.hr.employee-loans.voucher', $loan))->assertSessionHas('error');
        $voucher = FinanceVoucher::sole();
        $this->assertSame('1210', $voucher->items()->firstOrFail()->acc_no);
        $this->assertSame(5_000_000.0, (float) $voucher->total_amount);

        // Maret: sebelum bulan mulai. April: cicilan pertama; hitung ulang tidak menggandakan.
        $this->assertSame(0, PayrollCalculator::calculate($march->refresh())->adjustments()->count());
        $april = $this->makeRun(4);
        PayrollCalculator::calculate($april);
        $april = PayrollCalculator::calculate($april->refresh());
        $adj = $april->adjustments()->sole();
        $this->assertSame([1_666_667.0, 'kasbon', $loan->id], [(float) $adj->amount, $adj->type, $adj->employee_loan_id]);
        $this->assertStringContainsString('(1/3)', $adj->label);
        $this->assertSame(1_666_667.0, (float) $april->payslips()->firstOrFail()->lines()->where('code', 'kasbon')->sum('amount'));

        // Cicilan otomatis tidak bisa dihapus lewat layar penyesuaian.
        $this->actingAs($this->user(Access::SDM))->delete(route('admin.payroll.runs.adjustments.destroy', [$april, $adj]))->assertSessionHas('error');
        $this->assertSame(1, PayrollAdjustment::count());

        // Dicatat terbayar saat periode disetujui.
        $this->assertSame(0.0, $loan->repaid());
        $this->payAndApprove($april->refresh());
        $this->assertSame(1_666_667.0, $loan->repaid());

        foreach ([5, 6] as $month) {
            $this->payAndApprove($this->makeRun($month));
        }
        $loan->refresh();
        $this->assertSame(5_000_000.0, $loan->repaid(), 'cicilan terakhir menyesuaikan sisa');
        $this->assertTrue($loan->isSettled());
        $this->assertSame('settled', $loan->stage());
        $this->assertSame(0, PayrollCalculator::calculate($this->makeRun(7))->adjustments()->count());

        $this->actingAs($me->user)->post(route('admin.mobile.ajuan.loan.store'), ['amount' => '1.000.000', 'installments' => 2, 'reason' => 'baru'])->assertSessionHasNoErrors();
    }

    public function test_rejection_needs_a_reason_and_only_the_boss_or_hr_decides(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $other = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id], paid: true);
        $loan = $this->file($me);

        $this->actingAs($other->user)->post(route('admin.mobile.persetujuan.approve', ['loan', $loan->id]))->assertSessionHas('error');
        $this->actingAs($me->user)->post(route('admin.hr.employee-loans.approve', $loan))->assertForbidden();
        $this->actingAs($boss->user)->post(route('admin.mobile.persetujuan.reject', ['loan', $loan->id]), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.mobile.persetujuan.reject', ['loan', $loan->id]), ['note' => 'Belum bisa bulan ini'])->assertSessionHas('success');
        $this->assertSame('rejected', $loan->fresh()->status);

        // Setelah ditolak, karyawan boleh mengajukan lagi.
        $this->file($me, 2_000_000, 2);
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.index', ['kind' => 'loan']))->assertOk();
        $this->actingAs($boss->user)->get(route('admin.hr.employee-loans.index'))->assertOk();
    }

    /** Pinjaman Rp5 juta / 3 bulan yang sudah disetujui atasan dan dicairkan; cicilan pertama April 2026. */
    private function runningLoan(?Employee &$me = null, int $amount = 5_000_000): EmployeeLoan
    {
        $boss = $this->staff(Access::MANAJER);
        $finance = $this->staff(Access::KEUANGAN);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id], paid: true);
        $loan = $this->file($me, $amount, 12);
        $this->actingAs($boss->user)->post(route('admin.mobile.persetujuan.approve', ['loan', $loan->id]))->assertSessionHas('success');
        $this->actingAs($finance->user)->post(route('admin.hr.employee-loans.voucher', $loan))->assertRedirect();

        return $loan->refresh();
    }

    public function test_hr_can_postpone_an_installment_twice_and_the_loan_stretches(): void
    {
        $loan = $this->runningLoan($me);
        $hr = $this->user(Access::SDM);

        $april = PayrollCalculator::calculate($this->makeRun(4));
        $this->assertSame(1, $april->adjustments()->count());

        $this->actingAs($me->user)->post(route('admin.hr.employee-loans.postpone', $loan))->assertForbidden();
        Carbon::setTestNow(now()->addMinute());
        $this->actingAs($hr)->post(route('admin.hr.employee-loans.postpone', $loan))->assertSessionHas('success');
        $this->actingAs($this->user(Access::KEUANGAN))->post(route('admin.payroll.runs.approve', $april))->assertSessionHas('error'); // sudah basi: hitung ulang dulu
        $this->assertSame(0, PayrollCalculator::calculate($april->refresh())->adjustments()->count());

        $this->actingAs($hr)->post(route('admin.hr.employee-loans.postpone', $loan))->assertSessionHas('success');
        $this->post(route('admin.hr.employee-loans.postpone', $loan))->assertSessionHas('error'); // batas dua kali
        $this->assertSame([[2026, 4], [2026, 5]], LoanSkip::orderBy('month')->get()->map(fn ($k) => [$k->year, $k->month])->all());

        $this->assertSame(0, PayrollCalculator::calculate($this->makeRun(5))->adjustments()->count());
        $june = PayrollCalculator::calculate($this->makeRun(6));
        $this->assertStringEndsWith('(1/12)', $june->adjustments()->sole()->label);

        // Karyawan melihat penundaannya di riwayat pengajuan.
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.show', ['loan', $loan->id]))->assertOk()
            ->assertInertia(fn ($p) => $p->where('history.1.label', 'Disetujui')->where('history.2.label', 'Cicilan ditunda'));
    }

    public function test_the_whole_balance_is_deducted_from_the_final_pay_of_someone_who_leaves(): void
    {
        $loan = $this->runningLoan($me);
        $me->update(['status' => 'resigned', 'end_date' => '2026-04-20']);
        Opening::create(['employee_id' => $me->id, 'year' => 2026, 'months' => 3, 'gross' => 30_000_000, 'deductions' => 0, 'pph21' => 0]); // gaji terakhir = masa pajak terakhir

        $this->actingAs($this->user(Access::SDM))->post(route('admin.hr.employee-loans.postpone', $loan))->assertSessionHas('error'); // sudah keluar: tidak ada yang ditunda
        $run = PayrollCalculator::calculate($this->makeRun(4));
        $adj = $run->adjustments()->sole();
        $this->assertSame(5_000_000.0, (float) $adj->amount);
        $this->assertStringContainsString('Pelunasan', $adj->label);

        $this->payAndApprove($run->refresh());
        $this->assertTrue($loan->refresh()->isSettled());
    }

    public function test_a_final_pay_too_small_for_the_loan_is_trimmed_instead_of_going_negative(): void
    {
        $loan = $this->runningLoan($me, 30_000_000);
        $me->update(['status' => 'resigned', 'end_date' => '2026-04-20']);
        Opening::create(['employee_id' => $me->id, 'year' => 2026, 'months' => 3, 'gross' => 30_000_000, 'deductions' => 0, 'pph21' => 0]);

        $run = PayrollCalculator::calculate($this->makeRun(4));
        $slip = $run->payslips()->sole();
        $this->assertGreaterThanOrEqual(0, (float) $slip->net_pay);
        $this->assertLessThan(30_000_000, (float) $run->adjustments()->sole()->amount);
        $this->assertStringContainsString('dikurangi', implode(' ', $slip->details['warnings']));

        $this->payAndApprove($run->refresh()); // tidak tersumbat gaji negatif
        $loan->refresh();
        $this->assertFalse($loan->isSettled());
        $this->assertGreaterThan(0, $loan->remaining());
        $this->assertSame(30_000_000.0 - (float) $loan->repaid(), $loan->remaining());
    }

    public function test_approving_a_run_tells_each_employee_their_slip_is_out(): void
    {
        $me = $this->staff(Access::KARYAWAN, paid: true);
        $this->payAndApprove($this->makeRun(4));

        $this->assertSame(['Slip gaji terbit'], $me->user->fresh()->notifications->pluck('data.title')->all());
    }

    public function test_the_morning_reminder_counts_only_requests_waiting_more_than_three_days(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $late = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id], paid: true);
        $fresh = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id], paid: true);
        $this->file($late)->forceFill(['created_at' => now()->subDays(5)])->save();
        $this->file($fresh);

        $this->artisan('mobile:remind-approvals')->assertSuccessful();
        $this->artisan('mobile:remind-approvals')->assertSuccessful(); // sekali sehari

        $reminders = $boss->user->fresh()->notifications->where('data.title', 'Pengajuan menunggu keputusan');
        $this->assertCount(1, $reminders);
        $this->assertStringContainsString('1 pengajuan', $reminders->first()->data['body']);
        $this->assertCount(0, $late->user->fresh()->notifications->where('data.title', 'Pengajuan menunggu keputusan'));
    }
}
