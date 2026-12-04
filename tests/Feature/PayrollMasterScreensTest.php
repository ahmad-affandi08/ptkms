<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\Opening;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Domain\Payroll\Support\PayrollSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar data induk penggajian: komponen gaji, gaji karyawan (+ saldo awal pajak), dan aturan penggajian. */
class PayrollMasterScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role = '', array $attributes = []): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function makeComponent(string $code = 'TRN', bool $active = true): PayrollComponent
    {
        return PayrollComponent::create(['code' => $code, 'name' => "Komponen {$code}", 'is_active' => $active]);
    }

    /** @return array<string, mixed> */
    private function compPayload(array $over = []): array
    {
        return [
            'base_salary' => 8_000_000, 'tax_status' => 'K/1', 'tax_borne_by' => 'employee',
            'bpjs_kes' => true, 'bpjs_jht' => true, 'bpjs_jp' => false, 'bpjs_jkk' => true, 'bpjs_jkm' => true, 'jkk_rate' => '', 'notes' => 'Catatan uji',
            'items' => [], ...$over,
        ];
    }

    public function test_every_screen_renders_for_hr_and_director(): void
    {
        $worker = Employee::factory()->create();
        $comp = $this->makeComponent();
        foreach ([[Access::SDM, false], [Access::DIREKTUR, true]] as [$role, $settings]) {
            $this->actingAs($this->staff($role)->user);
            $this->get(route('admin.payroll.components.index'))->assertInertia(fn (Assert $p) => $p->component('admin/payroll/components/index')->where('can.manage', true)->has('table.data'));
            $this->get(route('admin.payroll.compensations.index'))->assertInertia(fn (Assert $p) => $p->component('admin/payroll/compensations/index')->where('can.manage', true));
            $this->get(route('admin.payroll.compensations.edit', $worker))->assertInertia(fn (Assert $p) => $p->component('admin/payroll/compensations/form')->where('isNew', true)
                ->has('options.components', 1)->where('values.tax_status', 'TK/0'));
            $this->get(route('admin.payroll.settings.edit'))->assertStatus($settings ? 200 : 403);
        }
        $this->get(route('admin.payroll.settings.edit'))->assertInertia(fn (Assert $p) => $p->component('admin/payroll/settings/form')->where('values.jp_cap', PayrollSettings::DEFAULTS['jp_cap'])->where('updatedAt', null));
        $this->assertNotNull($comp->id);
    }

    public function test_plain_employee_is_refused_everywhere(): void
    {
        $worker = Employee::factory()->create();
        $comp = $this->makeComponent();
        $this->actingAs($this->staff(Access::KARYAWAN)->user);

        $this->get(route('admin.payroll.components.index'))->assertForbidden();
        $this->get(route('admin.payroll.compensations.index'))->assertForbidden();
        // Pengikat {employee} milik SDM berjalan lebih dulu: karyawan di luar cakupan (tanpa karyawan.lihat) 404, bukan 403.
        $this->get(route('admin.payroll.compensations.edit', $worker))->assertNotFound();
        $this->get(route('admin.payroll.settings.edit'))->assertForbidden();
        $this->post(route('admin.payroll.components.store'), ['code' => 'X', 'name' => 'X', 'in_wage' => true, 'taxable' => true, 'is_active' => true])->assertForbidden();
        $this->delete(route('admin.payroll.components.destroy', $comp))->assertForbidden();
        $this->put(route('admin.payroll.compensations.update', $worker), $this->compPayload())->assertNotFound();
        $this->put(route('admin.payroll.settings.update'), PayrollSettings::DEFAULTS)->assertForbidden();
    }

    public function test_finance_sees_numbers_but_cannot_change_anything(): void
    {
        $worker = Employee::factory()->create(['full_name' => 'Budi Uji']);
        Compensation::create(['employee_id' => $worker->id, 'base_salary' => 7_500_000, 'tax_status' => 'TK/0']);
        $this->makeComponent();
        Employee::factory()->create(['full_name' => 'Belum Terisi']);
        $this->actingAs($this->staff(Access::KEUANGAN)->user);

        $this->get(route('admin.payroll.components.index'))->assertInertia(fn (Assert $p) => $p->where('can.manage', false)->where('urls.store', null)->where('table.data.0.update_url', null)->where('table.data.0.destroy_url', null));
        // Keuangan tidak punya karyawan.lihat, tetapi tetap melihat semua karyawan aktif di daftar gaji.
        $this->get(route('admin.payroll.compensations.index'))->assertInertia(fn (Assert $p) => $p->where('can.manage', false)->where('table.meta.total', 3)
            ->where('table.data.0.url', null)->where('table.data.0.full_name', fn ($n) => is_string($n)));
        $this->get(route('admin.payroll.compensations.index', ['search' => 'Budi']))->assertInertia(fn (Assert $p) => $p->where('table.data.0.base_salary', '7500000.00')->where('table.data.0.filled', true));
        $this->get(route('admin.payroll.compensations.edit', $worker))->assertNotFound(); // Keuangan tanpa karyawan.lihat: pengikat {employee} 404
        $this->post(route('admin.payroll.components.store'), ['code' => 'X', 'name' => 'X', 'in_wage' => true, 'taxable' => true, 'is_active' => true])->assertForbidden();
        $this->put(route('admin.payroll.compensations.opening', $worker), ['year' => 2026, 'months' => 0, 'gross' => 0, 'deductions' => 0, 'pph21' => 0])->assertNotFound();
        $this->get(route('admin.payroll.settings.edit'))->assertForbidden();
    }

    public function test_compensation_list_filters_filled_and_unfilled(): void
    {
        $hr = $this->staff(Access::SDM);
        $filled = Employee::factory()->create(['full_name' => 'Sudah Isi']);
        Compensation::create(['employee_id' => $filled->id, 'base_salary' => 5_000_000, 'tax_status' => 'TK/0']);
        $gone = Employee::factory()->create(['status' => 'resigned']);
        $this->actingAs($hr->user);

        $this->get(route('admin.payroll.compensations.index', ['filters' => ['filled' => 'no']]))->assertInertia(fn (Assert $p) => $p
            ->where('table.meta.total', 1)->where('table.data.0.employee_no', $hr->employee_no)->where('table.data.0.filled', false)->where('table.data.0.base_salary', null));
        $this->get(route('admin.payroll.compensations.index', ['filters' => ['filled' => 'yes']]))->assertInertia(fn (Assert $p) => $p->where('table.meta.total', 1)->where('table.data.0.full_name', 'Sudah Isi'));
        $this->assertNotSame('active', $gone->status);
    }

    public function test_component_code_is_normalised_and_unique_and_used_ones_cannot_be_deleted(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $payload = ['code' => ' transport ', 'name' => 'Tunjangan transport', 'in_wage' => false, 'taxable' => true, 'is_active' => true];

        $this->post(route('admin.payroll.components.store'), $payload)->assertSessionHas('success');
        $comp = PayrollComponent::where('code', 'TRANSPORT')->firstOrFail();
        $this->assertFalse($comp->in_wage);

        $this->post(route('admin.payroll.components.store'), [...$payload, 'code' => 'Transport'])->assertSessionHasErrors('code');
        $this->post(route('admin.payroll.components.store'), [...$payload, 'code' => 'UANG MAKAN'])->assertSessionHasErrors('code');
        $this->put(route('admin.payroll.components.update', $comp), [...$payload, 'code' => 'TRANSPORT', 'name' => 'Transport bulanan'])->assertSessionHas('success');
        $this->assertSame('Transport bulanan', $comp->refresh()->name);

        $worker = Employee::factory()->create();
        $c = Compensation::create(['employee_id' => $worker->id, 'base_salary' => 1, 'tax_status' => 'TK/0']);
        $c->items()->create(['component_id' => $comp->id, 'amount' => 300_000]);
        $this->get(route('admin.payroll.components.index'))->assertInertia(fn (Assert $p) => $p->where('table.data.0.employees_count', 1));

        $this->delete(route('admin.payroll.components.destroy', $comp))->assertSessionHas('error', fn ($m) => str_contains($m, 'Nonaktifkan'));
        $this->assertModelExists($comp);

        $c->items()->delete();
        $this->delete(route('admin.payroll.components.destroy', $comp))->assertSessionHas('success');
        $this->assertModelMissing($comp);
    }

    public function test_compensation_is_saved_with_items_and_bpjs_flags(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $worker = Employee::factory()->create();
        [$jab, $trn] = [$this->makeComponent('JAB'), $this->makeComponent('TRN')];

        $this->put(route('admin.payroll.compensations.update', $worker), $this->compPayload(['jkk_rate' => 0.54, 'items' => [
            ['component_id' => $jab->id, 'amount' => 1_500_000], ['component_id' => $trn->id, 'amount' => 400_000],
        ]]))->assertRedirect(route('admin.payroll.compensations.index'))->assertSessionHas('success');

        $comp = Compensation::where('employee_id', $worker->id)->firstOrFail();
        $this->assertSame('K/1', $comp->tax_status);
        $this->assertSame([true, true, false, true, true], [$comp->bpjs_kes, $comp->bpjs_jht, $comp->bpjs_jp, $comp->bpjs_jkk, $comp->bpjs_jkm]);
        $this->assertSame('0.54', $comp->jkk_rate);
        $this->assertEqualsCanonicalizing([1_500_000.0, 400_000.0], $comp->items->map(fn ($i) => (float) $i->amount)->all());

        // Simpan ulang menyinkronkan item (yang dibuang hilang) tanpa membuat Compensation kedua.
        $this->put(route('admin.payroll.compensations.update', $worker), $this->compPayload(['base_salary' => 9_000_000, 'items' => [['component_id' => $trn->id, 'amount' => 450_000]]]))->assertSessionHas('success');
        $this->assertSame(1, Compensation::where('employee_id', $worker->id)->count());
        $comp->refresh();
        $this->assertSame('9000000.00', $comp->base_salary);
        $this->assertNull($comp->jkk_rate);
        $this->assertSame([$trn->id], $comp->items->pluck('component_id')->all());

        $this->get(route('admin.payroll.compensations.edit', $worker))->assertInertia(fn (Assert $p) => $p->where('isNew', false)->where('values.base_salary', 9_000_000)
            ->where('values.items.0.component_id', (string) $trn->id)->where('values.bpjs_jp', false));
    }

    public function test_compensation_rejects_bad_input(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $worker = Employee::factory()->create();
        $jab = $this->makeComponent('JAB');
        $off = $this->makeComponent('OFF', active: false);
        $url = route('admin.payroll.compensations.update', $worker);

        $this->put($url, $this->compPayload(['tax_status' => 'K/5']))->assertSessionHasErrors('tax_status');
        $this->put($url, $this->compPayload(['tax_status' => 'K/I']))->assertSessionHasErrors('tax_status');
        $this->put($url, $this->compPayload(['tax_borne_by' => 'orang lain']))->assertSessionHasErrors('tax_borne_by');
        $this->put($url, $this->compPayload(['base_salary' => -1]))->assertSessionHasErrors('base_salary');
        $this->put($url, $this->compPayload(['items' => [['component_id' => $jab->id, 'amount' => 1], ['component_id' => $jab->id, 'amount' => 2]]]))->assertSessionHasErrors('items.1.component_id');
        $this->put($url, $this->compPayload(['items' => [['component_id' => 9999, 'amount' => 1]]]))->assertSessionHasErrors('items.0.component_id');
        $this->put($url, $this->compPayload(['items' => [['component_id' => $off->id, 'amount' => 1]]]))->assertSessionHasErrors('items.0.component_id');
        $this->put($url, $this->compPayload(['items' => [['component_id' => $jab->id, 'amount' => 0]]]))->assertSessionHasErrors('items.0.amount');
        $this->assertDatabaseMissing('employee_compensations', ['employee_id' => $worker->id]);

        // Komponen yang sudah melekat tetap boleh dipertahankan walau kemudian dinonaktifkan.
        $comp = Compensation::create(['employee_id' => $worker->id, 'base_salary' => 1, 'tax_status' => 'TK/0']);
        $comp->items()->create(['component_id' => $off->id, 'amount' => 5]);
        $this->put($url, $this->compPayload(['items' => [['component_id' => $off->id, 'amount' => 10]]]))->assertSessionHasNoErrors();
    }

    public function test_form_warns_about_missing_tax_id_without_exposing_it_and_derives_status(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $married = Employee::factory()->create(['marital_status' => 'K', 'dependents' => 2, 'nik' => '3201010101010009']);
        $bare = Employee::factory()->create(['marital_status' => 'TK', 'dependents' => 0]);

        $this->get(route('admin.payroll.compensations.edit', $married))->assertInertia(fn (Assert $p) => $p->where('derivedStatus', 'K/2')->where('values.tax_status', 'K/2')
            ->where('employee.missing_tax_id', false)->missing('employee.nik'));
        $this->get(route('admin.payroll.compensations.edit', $bare))->assertInertia(fn (Assert $p) => $p->where('employee.missing_tax_id', true)->where('derivedStatus', 'TK/0'));
    }

    public function test_opening_balance_is_saved_per_year_and_validated(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $worker = Employee::factory()->create();
        $url = route('admin.payroll.compensations.opening', $worker);
        $payload = ['year' => 2026, 'months' => 3, 'gross' => 30_000_000, 'deductions' => 900_000, 'pph21' => 1_200_000];

        $this->put($url, $payload)->assertSessionHas('success');
        $this->put($url, [...$payload, 'months' => 4])->assertSessionHas('success');
        $this->assertSame(1, Opening::where('employee_id', $worker->id)->count());
        $opening = Opening::where('employee_id', $worker->id)->firstOrFail();
        $this->assertSame([2026, 4, '30000000.00', '1200000.00'], [$opening->year, $opening->months, $opening->gross, $opening->pph21]);

        $this->put($url, [...$payload, 'year' => 2027])->assertSessionHas('success');
        $this->assertSame(2, Opening::where('employee_id', $worker->id)->count());
        $this->put($url, [...$payload, 'months' => 12])->assertSessionHasErrors('months');
        $this->put($url, [...$payload, 'pph21' => -5])->assertSessionHasErrors('pph21');
        $this->put($url, [...$payload, 'year' => 1999])->assertSessionHasErrors('year');

        $this->get(route('admin.payroll.compensations.edit', $worker))->assertInertia(fn (Assert $p) => $p->where('openings.2026.months', 4)->where('openings.2027.gross', 30_000_000));
    }

    public function test_settings_are_validated_stored_and_read_back(): void
    {
        $this->actingAs($this->staff(Access::DIREKTUR)->user);
        $url = route('admin.payroll.settings.update');
        $new = [...PayrollSettings::DEFAULTS, 'jp_cap' => 11_086_300, 'kes_employer_pct' => 4.5, 'overtime_divisor' => 170, 'absence_deduction' => false, 'pay_day' => 28, 'net_round' => 1000, 'thr_round_days' => 15];

        $this->put($url, $new)->assertSessionHas('success');
        $all = PayrollSettings::all();
        $this->assertSame(11_086_300, $all['jp_cap']);
        $this->assertSame(4.5, $all['kes_employer_pct']);
        $this->assertFalse($all['absence_deduction']);
        $this->assertEqualsCanonicalizing(array_keys(PayrollSettings::DEFAULTS), array_keys(Setting::get('payroll')));
        $this->get(route('admin.payroll.settings.edit'))->assertInertia(fn (Assert $p) => $p->where('values.jp_cap', 11_086_300)->where('values.pay_day', 28)->whereNot('updatedAt', null));

        foreach ([['kes_employee_pct', 101], ['jkm_pct', -1], ['jp_cap', 0], ['kes_cap', 'abc'], ['overtime_divisor', 0], ['overtime_divisor', 501], ['pay_day', 29], ['pay_day', 0], ['thr_round_days', 31], ['net_round', 0]] as [$key, $bad]) {
            $this->put($url, [...$new, $key => $bad])->assertSessionHasErrors($key);
        }
        $missing = $new;
        unset($missing['jkk_rate']);
        $this->put($url, $missing)->assertSessionHasErrors('jkk_rate');
        $this->assertSame(11_086_300, PayrollSettings::get('jp_cap'));
    }

    public function test_new_settings_apply_to_the_next_payslip_calculation(): void
    {
        $this->actingAs($this->staff(Access::DIREKTUR)->user);
        $worker = Employee::factory()->create(['join_date' => '2024-01-01', 'nik' => '3201010101010001', 'marital_status' => 'TK', 'dependents' => 0]);
        Compensation::create(['employee_id' => $worker->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0']);
        $run = PayrollRun::create(['year' => 2026, 'month' => 3, 'title' => 'Gaji Maret 2026']);

        $slip = fn () => PayrollCalculator::calculate($run)->payslips()->where('employee_id', $worker->id)->firstOrFail();
        $this->assertSame(400_000.0, (float) $slip()->kes_employer); // 4% bawaan

        $this->put(route('admin.payroll.settings.update'), [...PayrollSettings::DEFAULTS, 'kes_employer_pct' => 5.0])->assertSessionHas('success');
        $this->assertSame(500_000.0, (float) $slip()->kes_employer);
    }
}
