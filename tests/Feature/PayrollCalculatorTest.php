<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Models\Payslip;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Payroll\Support\Pph21;
use Carbon\Carbon;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rangkaian perhitungan slip: data kompensasi → BPJS → PPh 21 → gaji bersih. Aturan pajaknya sendiri diuji di PayrollEngineTest. */
class PayrollCalculatorTest extends TestCase
{
    use RefreshDatabase;

    private function employee(array $comp = [], array $attrs = []): Employee
    {
        $employee = Employee::factory()->create(['join_date' => '2024-01-01', 'nik' => '3201010101010001', 'marital_status' => 'TK', 'dependents' => 0, ...$attrs]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0', ...$comp]);

        return $employee;
    }

    private function period(int $year = 2026, int $month = 3): PayrollRun
    {
        return PayrollRun::create(['year' => $year, 'month' => $month, 'title' => "Gaji {$month}/{$year}"]);
    }

    private function slip(PayrollRun $run, Employee $employee): Payslip
    {
        return $run->payslips()->where('employee_id', $employee->id)->firstOrFail();
    }

    public function test_a_regular_month_applies_bpjs_then_ter(): void
    {
        $employee = $this->employee();
        $comp = PayrollComponent::create(['code' => 'JAB', 'name' => 'Tunjangan jabatan', 'in_wage' => true]);
        $transport = PayrollComponent::create(['code' => 'TRN', 'name' => 'Transport', 'in_wage' => false]);
        $employee->compensation->items()->createMany([['component_id' => $comp->id, 'amount' => 2_000_000], ['component_id' => $transport->id, 'amount' => 500_000]]);

        $run = PayrollCalculator::calculate($this->period());
        $slip = $this->slip($run, $employee);

        $this->assertSame('calculated', $run->status);
        $this->assertSame(12_500_000.0, (float) $slip->gross_cash);
        // Upah BPJS 12 juta: Kesehatan 4%/1%, JHT 3,7%/2%, JP (batas 10.547.400) 2%/1%, JKK 0,24%, JKM 0,30%.
        $this->assertSame([480_000.0, 120_000.0, 444_000.0, 240_000.0, 210_948.0, 105_474.0, 28_800.0, 36_000.0], [
            (float) $slip->kes_employer, (float) $slip->kes_employee, (float) $slip->jht_employer, (float) $slip->jht_employee,
            (float) $slip->jp_employer, (float) $slip->jp_employee, (float) $slip->jkk, (float) $slip->jkm,
        ]);
        // Bruto pajak = 12,5 juta + JKK + JKM + BPJS Kesehatan perusahaan = 13.044.800 → TER A 5% = 652.240.
        $this->assertSame(13_044_800.0, (float) $slip->taxable_gross);
        $this->assertSame(652_240.0, (float) $slip->pph21);
        $this->assertSame('ter', $slip->pph21_method);
        $this->assertSame(12_500_000.0 - 120_000 - 240_000 - 105_474 - 652_240, (float) $slip->net_pay);
        $this->assertSame((float) $run->fresh()->total_net, (float) $slip->net_pay);
        $this->assertTrue($slip->lines()->where('code', 'pph21')->exists());
        $this->assertSame(5, $slip->lines()->where('kind', 'employer')->count());
    }

    public function test_adjustments_overtime_and_company_paid_tax(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false, 'tax_borne_by' => 'company']);
        $run = $this->period();
        $run->adjustments()->create(['employee_id' => $employee->id, 'kind' => 'earning', 'type' => 'bonus', 'label' => 'Bonus target', 'amount' => 3_000_000, 'taxable' => true]);
        $run->adjustments()->create(['employee_id' => $employee->id, 'kind' => 'deduction', 'type' => 'kasbon', 'label' => 'Cicilan kasbon', 'amount' => 500_000]);

        $slip = $this->slip(PayrollCalculator::calculate($run), $employee);

        $this->assertSame(13_000_000.0, (float) $slip->gross_cash);
        // Pajak ditanggung perusahaan: tunjangan pajak sama dengan PPh 21 yang dipotong, jadi gaji bersih hanya turun oleh kasbon.
        $this->assertGreaterThan(0, (float) $slip->tax_allowance);
        $this->assertEqualsWithDelta((float) $slip->tax_allowance, (float) $slip->pph21, 1.0);
        $this->assertEqualsWithDelta(13_000_000.0 - 500_000, (float) $slip->net_pay, 1.0);
        $this->assertSame(500_000.0, (float) $slip->deductions_other);
    }

    public function test_december_recalculates_the_year_from_history_and_opening_balance(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false]);
        $monthly = 10_000_000;
        $withheld = Pph21::ter('TK/0', $monthly) * 11;
        Opening::create(['employee_id' => $employee->id, 'year' => 2026, 'months' => 11, 'gross' => $monthly * 11, 'deductions' => 0, 'pph21' => $withheld]);

        $slip = $this->slip(PayrollCalculator::calculate($this->period(2026, 12)), $employee);

        $expected = Pph21::finalMonth('TK/0', $monthly * 12, 0, 12, $withheld);
        $this->assertSame('final', $slip->pph21_method);
        $this->assertSame((float) $expected['due'], (float) $slip->pph21);
        $this->assertNull($slip->details['blocker']);
        $this->assertSame($expected['annual_tax'], $slip->details['final']['annual_tax']);
    }

    public function test_december_without_history_is_flagged_instead_of_guessed(): void
    {
        $employee = $this->employee();
        $slip = $this->slip(PayrollCalculator::calculate($this->period(2026, 12)), $employee);

        $this->assertSame('saldo_awal', $slip->details['blocker']);
        $this->assertSame('ter', $slip->pph21_method);
    }

    public function test_earlier_months_in_the_system_feed_the_final_month(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false], ['join_date' => '2026-10-01']);
        foreach ([10, 11] as $m) {
            PayrollCalculator::calculate($this->period(2026, $m));
        }
        $slip = $this->slip(PayrollCalculator::calculate($this->period(2026, 12)), $employee);

        $this->assertSame('final', $slip->pph21_method);
        $withheld = 2 * Pph21::ter('TK/0', 10_000_000);
        $this->assertSame(30_000_000, $slip->details['final']['gross']);
        $this->assertSame($withheld, $slip->details['final']['withheld']);
        $this->assertSame((float) Pph21::finalMonth('TK/0', 30_000_000, 0, 3, $withheld)['due'], (float) $slip->pph21);
    }

    public function test_a_resigned_employee_gets_the_final_calculation_in_the_leaving_month(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false], ['join_date' => '2026-01-01', 'status' => 'resigned', 'end_date' => '2026-03-31']);
        foreach ([1, 2] as $m) {
            PayrollCalculator::calculate($this->period(2026, $m));
        }
        $slip = $this->slip(PayrollCalculator::calculate($this->period(2026, 3)), $employee);

        $this->assertSame('final', $slip->pph21_method);
        $this->assertSame(30_000_000, $slip->details['final']['gross']);
    }

    public function test_mid_month_joiner_is_prorated_by_workdays(): void
    {
        $employee = $this->employee(['bpjs_kes' => false, 'bpjs_jht' => false, 'bpjs_jp' => false, 'bpjs_jkk' => false, 'bpjs_jkm' => false], ['join_date' => '2026-03-16']);
        $slip = $this->slip(PayrollCalculator::calculate($this->period()), $employee);

        // Maret 2026: 22 hari kerja; sejak 16 Maret 12 hari kerja.
        $this->assertSame(22, $slip->workdays);
        $this->assertSame(0.5455, (float) $slip->prorate);
        $this->assertSame((float) floor(10_000_000 * 12 / 22), (float) $slip->base_salary);
    }

    public function test_thr_is_filled_per_service_length_and_replaced_on_refill(): void
    {
        $long = $this->employee();
        $short = $this->employee([], ['join_date' => '2026-01-01']);
        $this->employee([], ['join_date' => '2026-03-10']);
        $run = $this->period();

        $this->assertSame(2, PayrollCalculator::fillThr($run, Carbon::parse('2026-03-20')));
        $this->assertSame(2, PayrollCalculator::fillThr($run, Carbon::parse('2026-03-20')), 'mengisi ulang tidak menggandakan');
        $this->assertSame(10_000_000.0, (float) $run->adjustments()->where('employee_id', $long->id)->value('amount'));
        $this->assertSame(1_666_666.0, (float) $run->adjustments()->where('employee_id', $short->id)->value('amount'));

        $slip = $this->slip(PayrollCalculator::calculate($run), $long);
        $this->assertSame(10_000_000.0, (float) $slip->thr);
        $this->assertTrue($slip->lines()->where('code', 'thr')->exists());
    }

    public function test_an_approved_run_cannot_be_recalculated_and_an_empty_run_is_refused(): void
    {
        $run = $this->period();
        $this->expectException(DomainException::class);
        PayrollCalculator::calculate($run); // belum ada karyawan bergaji
    }

    public function test_approved_runs_are_locked(): void
    {
        $this->employee();
        $run = PayrollCalculator::calculate($this->period());
        $run->update(['status' => 'approved']);

        $this->expectException(DomainException::class);
        PayrollCalculator::calculate($run);
    }
}
