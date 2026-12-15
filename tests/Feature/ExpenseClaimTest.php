<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Mobile\Http\Controllers\PersetujuanFeed;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Klaim biaya karyawan: pengajuan dari ponsel dengan foto nota, persetujuan atasan/SDM, dan voucher pembayaran Keuangan. */
class ExpenseClaimTest extends TestCase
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
        Storage::fake('local');
        Chart::ensure();
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role, array $attributes = []): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    /** @param array<string, mixed> $over */
    private function payload(array $over = []): array
    {
        return [
            'spent_on' => '2026-12-14', 'category' => 'transport', 'amount' => '125.000', 'description' => 'Bensin ke RS Pelita',
            'receipts' => [UploadedFile::fake()->image('nota.jpg', 600, 800)], ...$over,
        ];
    }

    private function claim(Employee $e): ExpenseClaim
    {
        $this->actingAs($e->user)->post(route('admin.mobile.ajuan.claim.store'), $this->payload())->assertSessionHasNoErrors();

        return ExpenseClaim::latest('id')->firstOrFail();
    }

    public function test_an_employee_files_a_claim_with_a_receipt_and_the_boss_is_told(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);

        $claim = $this->claim($me);

        $this->assertSame(125000.0, $claim->amount);
        $this->assertSame('pending', $claim->status);
        $this->assertStringContainsString('/KL/', $claim->number);
        $this->assertCount(1, $claim->getMedia('receipts'));
        $this->assertCount(1, $boss->user->notifications);
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.show', ['claim', $claim->id]))->assertOk();
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.index', ['kind' => 'claim']))->assertOk();
    }

    public function test_a_claim_needs_a_receipt_a_sane_amount_and_a_recent_date(): void
    {
        $me = $this->staff(Access::KARYAWAN);
        $this->actingAs($me->user);
        $url = route('admin.mobile.ajuan.claim.store');

        $this->post($url, $this->payload(['receipts' => []]))->assertSessionHasErrors('receipts');
        $this->post($url, $this->payload(['amount' => '0']))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload(['amount' => '60.000.000']))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload(['spent_on' => '2026-12-16']))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload(['spent_on' => '2026-08-01']))->assertSessionHasErrors('amount');
        $this->post($url, $this->payload(['category' => 'mobil']))->assertSessionHasErrors('category');
        $this->post($url, $this->payload(['receipts' => [UploadedFile::fake()->create('virus.exe', 10)]]))->assertSessionHasErrors('receipts.0');

        $this->assertSame(0, ExpenseClaim::count());
    }

    public function test_only_the_direct_boss_or_hr_decides_and_never_on_their_own_claim(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $other = $this->staff(Access::MANAJER);
        $hr = $this->staff(Access::SDM);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $claim = $this->claim($me);

        $this->assertSame(1, PersetujuanFeed::counts($boss->user)['claim']);
        $this->assertSame(0, PersetujuanFeed::counts($other->user)['claim']);
        $this->assertSame(1, PersetujuanFeed::counts($hr->user)['claim']);

        $this->actingAs($other->user)->post(route('admin.mobile.persetujuan.approve', ['claim', $claim->id]))->assertSessionHas('error');
        $this->actingAs($me->user)->post(route('admin.hr.expense-claims.approve', $claim))->assertForbidden();
        $this->assertSame('pending', $claim->fresh()->status);

        $this->actingAs($boss->user)->get(route('admin.mobile.persetujuan.show', ['claim', $claim->id]))->assertOk();
        $this->post(route('admin.mobile.persetujuan.approve', ['claim', $claim->id]))->assertSessionHas('success');
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame($boss->user->id, $claim->fresh()->decided_by);
    }

    public function test_a_rejection_needs_a_reason_and_the_owner_can_cancel_only_while_pending(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $claim = $this->claim($me);

        $this->actingAs($boss->user)->post(route('admin.mobile.persetujuan.reject', ['claim', $claim->id]), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.mobile.persetujuan.reject', ['claim', $claim->id]), ['note' => 'Nota tidak jelas'])->assertSessionHas('success');
        $this->assertSame('rejected', $claim->fresh()->status);
        $this->assertSame('Nota tidak jelas', $claim->fresh()->decision_note);

        $second = $this->claim($me);
        $this->actingAs($me->user)->post(route('admin.mobile.ajuan.cancel', ['claim', $second->id]))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $second->fresh()->status);
    }

    public function test_finance_makes_one_draft_voucher_for_an_approved_claim_and_receipts_stay_private(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $finance = $this->staff(Access::KEUANGAN);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id, 'bank_name' => 'BCA', 'bank_account_name' => 'Budi Santoso']);
        $claim = $this->claim($me);

        $this->actingAs($finance->user)->post(route('admin.hr.expense-claims.voucher', $claim))->assertSessionHas('error'); // belum disetujui
        $claim->approve($boss->user);

        $this->actingAs($me->user)->post(route('admin.hr.expense-claims.voucher', $claim))->assertForbidden();
        $this->actingAs($finance->user)->post(route('admin.hr.expense-claims.voucher', $claim))->assertRedirect();
        $this->post(route('admin.hr.expense-claims.voucher', $claim))->assertSessionHas('error'); // sudah dibuat

        $voucher = FinanceVoucher::sole();
        $this->assertSame('draft', $voucher->status);
        $this->assertSame('Budi Santoso', $voucher->pay_to);
        $this->assertSame(125000.0, (float) $voucher->total_amount);
        $this->assertSame($voucher->id, $claim->fresh()->finance_voucher_id);

        $media = $claim->getFirstMedia('receipts');
        $this->actingAs($finance->user)->get(route('admin.hr.expense-claims.receipts.show', [$claim, $media->id]))->assertOk();
        $stranger = $this->staff(Access::KARYAWAN);
        $this->actingAs($stranger->user)->get(route('admin.hr.expense-claims.receipts.show', [$claim, $media->id]))->assertNotFound();
    }

    public function test_the_back_office_list_shows_each_person_only_what_concerns_them(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $stranger = $this->staff(Access::KARYAWAN);
        $this->claim($me);

        $this->actingAs($boss->user)->get(route('admin.hr.expense-claims.index'))->assertOk()->assertInertia(fn ($p) => $p->where('table.data.0.employee', $me->full_name));
        $this->actingAs($stranger->user)->get(route('admin.hr.expense-claims.index'))->assertOk()->assertInertia(fn ($p) => $p->has('table.data', 0));
    }
}
