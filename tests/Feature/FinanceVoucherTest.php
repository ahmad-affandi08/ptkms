<?php

namespace Tests\Feature;

use App\Filament\Resources\FinanceVoucherResource;
use App\Filament\Resources\FinanceVoucherResource\Pages\CreateFinanceVoucher;
use App\Filament\Resources\FinanceVoucherResource\Pages\EditFinanceVoucher;
use App\Filament\Resources\FinanceVoucherResource\Pages\ListFinanceVouchers;
use App\Filament\Resources\FinanceVoucherResource\Pages\ViewFinanceVoucher;
use App\Filament\Resources\UserResource\Pages\ManageUsers;
use App\Filament\Widgets\FinanceStats;
use App\Models\FinanceVoucher;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use LogicException;
use Tests\TestCase;

class FinanceVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function user(string $role): User
    {
        return User::factory()->create(['role' => $role, 'is_active' => true]);
    }

    private function voucher(User $maker, string $status = 'draft'): FinanceVoucher
    {
        return FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => $status]);
    }

    public function test_only_finance_roles_and_admin_open_the_finance_menu(): void
    {
        foreach ([User::ROLE_FINANCE_MAKER, User::ROLE_FINANCE_CHECKER, User::ROLE_FINANCE_SIGNER, User::ROLE_ADMIN] as $role) {
            $this->actingAs($this->user($role))->get('/admin/finance-vouchers')->assertOk();
        }
        foreach ([User::ROLE_EDITOR, User::ROLE_SERVICE_ADMIN, User::ROLE_TECHNICIAN] as $role) {
            $this->actingAs($this->user($role))->get('/admin/finance-vouchers')->assertForbidden();
        }

        // Peran finance tidak menyentuh konten situs, laporan servis, maupun pengguna.
        $this->actingAs($this->user(User::ROLE_FINANCE_CHECKER));
        foreach (['/admin/products', '/admin/inquiries', '/admin/service-reports', '/admin/users', '/admin/site-settings'] as $url) {
            $this->get($url)->assertForbidden();
        }
    }

    public function test_maker_sees_only_own_vouchers_while_checker_sees_all(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $mine = $this->voucher($maker);
        $other = $this->voucher($this->user(User::ROLE_FINANCE_MAKER));

        $this->actingAs($maker);
        Livewire::test(ListFinanceVouchers::class)->assertCanSeeTableRecords([$mine])->assertCanNotSeeTableRecords([$other]);
        $this->get("/admin/finance-vouchers/{$other->id}")->assertNotFound();

        $this->actingAs($this->user(User::ROLE_FINANCE_CHECKER));
        Livewire::test(ListFinanceVouchers::class)->assertCanSeeTableRecords([$mine, $other]);
    }

    public function test_maker_creates_voucher_and_total_comes_from_items(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $this->actingAs($maker);

        Livewire::test(CreateFinanceVoucher::class)
            ->fillForm([
                'pay_to' => 'PT Pemasok Alat',
                'items' => [
                    ['acc_no' => '5-1', 'account_name' => 'Sparepart', 'description' => 'PSU', 'amount' => 1500000],
                    ['acc_no' => '5-2', 'account_name' => 'Ongkir', 'description' => null, 'amount' => 250000.5],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $voucher = FinanceVoucher::firstOrFail();
        $this->assertSame($maker->id, $voucher->maker_id);
        $this->assertSame('draft', $voucher->status);
        $this->assertSame('1750000.50', $voucher->total_amount);
        $this->assertMatchesRegularExpression('/^VCH-\d{8}-\d{6}-\d{3}$/', $voucher->voucher_no);
    }

    public function test_voucher_needs_an_item_with_positive_amount_and_unique_number(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $this->voucher($maker)->update(['voucher_no' => 'VCH-001']);
        $this->actingAs($maker);

        Livewire::test(CreateFinanceVoucher::class)
            ->fillForm(['pay_to' => 'X', 'voucher_no' => 'VCH-001', 'items' => [['acc_no' => '1', 'account_name' => 'a', 'amount' => 0]]])
            ->call('create')
            ->assertHasFormErrors(['voucher_no', 'items.0.amount']);

        Livewire::test(CreateFinanceVoucher::class)
            ->fillForm(['pay_to' => 'X', 'items' => []])
            ->call('create')
            ->assertHasFormErrors(['items']);
    }

    public function test_full_approval_flow_is_logged_and_files_are_kept_privately(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $checker = $this->user(User::ROLE_FINANCE_CHECKER);
        $signer = $this->user(User::ROLE_FINANCE_SIGNER);
        $voucher = $this->voucher($maker);

        $this->actingAs($maker);
        Livewire::test(ListFinanceVouchers::class)->callAction(TestAction::make('submit')->table($voucher))->assertHasNoErrors();
        $this->assertSame('submitted', $voucher->fresh()->status);

        $this->actingAs($checker);
        Livewire::test(ListFinanceVouchers::class)
            ->callAction(TestAction::make('approve')->table($voucher), ['qr' => UploadedFile::fake()->image('checker.png')])->assertHasNoErrors();
        $this->assertSame('approved', $voucher->fresh()->status);
        $this->assertSame($checker->id, $voucher->fresh()->checker_id);

        $this->actingAs($signer);
        Livewire::test(ListFinanceVouchers::class)
            ->callAction(TestAction::make('sign')->table($voucher), ['qr' => UploadedFile::fake()->image('signer.png')])->assertHasNoErrors();

        $voucher->refresh();
        $this->assertSame('signed', $voucher->status);
        $this->assertSame($signer->id, $voucher->signer_id);
        $this->assertNotNull($voucher->signed_at);
        $this->assertSame(['sign', 'approve', 'submit'], $voucher->logs->pluck('action')->all());
        $this->assertSame('local', $voucher->getFirstMedia('received')->disk);
        $this->assertNotNull($voucher->getFirstMedia('approved'));
    }

    public function test_each_step_is_only_available_to_its_role_and_status(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $checker = $this->user(User::ROLE_FINANCE_CHECKER);
        $signer = $this->user(User::ROLE_FINANCE_SIGNER);
        $draft = $this->voucher($maker);
        $submitted = $this->voucher($maker, 'submitted');
        $approved = $this->voucher($maker, 'approved');

        // Checker tidak bisa menyetujui draft; signer tidak bisa menandatangani yang baru diajukan; maker tidak bisa menyetujui.
        $this->assertFalse($draft->canReviewBy($checker));
        $this->assertTrue($submitted->canReviewBy($checker));
        $this->assertFalse($submitted->canSignBy($signer));
        $this->assertTrue($approved->canSignBy($signer));
        $this->assertFalse($submitted->canReviewBy($maker));
        $this->assertFalse($draft->canSubmitBy($checker));
        $this->assertFalse($draft->canSubmitBy($this->user(User::ROLE_FINANCE_MAKER)), 'maker lain tidak boleh mengajukan voucher orang lain');

        $this->expectException(LogicException::class);
        $draft->approve($checker);
    }

    public function test_signing_straight_from_submitted_is_refused(): void
    {
        $voucher = $this->voucher($this->user(User::ROLE_FINANCE_MAKER), 'submitted');

        $this->expectException(LogicException::class);
        $voucher->sign($this->user(User::ROLE_FINANCE_SIGNER), UploadedFile::fake()->image('x.png'));
    }

    public function test_rejection_needs_a_reason_then_maker_can_fix_and_resubmit(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $checker = $this->user(User::ROLE_FINANCE_CHECKER);
        $voucher = $this->voucher($maker, 'submitted');

        $this->actingAs($checker);
        Livewire::test(ViewFinanceVoucher::class, ['record' => $voucher->id])
            ->callAction('reject', ['note' => ''])->assertHasActionErrors(['note' => 'required']);
        Livewire::test(ViewFinanceVoucher::class, ['record' => $voucher->id])
            ->callAction('reject', ['note' => 'Nominal tidak sesuai invoice'])->assertHasNoActionErrors();

        $voucher->refresh();
        $this->assertSame('rejected', $voucher->status);
        $this->assertSame('Nominal tidak sesuai invoice', $voucher->logs()->first()->note);

        $this->actingAs($maker);
        Livewire::test(EditFinanceVoucher::class, ['record' => $voucher->id])
            ->fillForm(['pay_to' => 'PT Pemasok Benar'])->call('save')->assertHasNoFormErrors();
        $this->assertSame('PT Pemasok Benar', $voucher->fresh()->pay_to);

        $voucher->submit($maker);
        $this->assertSame('submitted', $voucher->fresh()->status);
    }

    public function test_maker_cannot_edit_after_submitting_and_nobody_can_delete(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $voucher = $this->voucher($maker, 'submitted');

        $this->actingAs($maker)->get("/admin/finance-vouchers/{$voucher->id}/edit")->assertForbidden();
        $this->get("/admin/finance-vouchers/{$voucher->id}")->assertOk();

        foreach ([User::ROLE_ADMIN, User::ROLE_FINANCE_CHECKER] as $role) {
            $this->actingAs($this->user($role))->get("/admin/finance-vouchers/{$voucher->id}/edit")->assertForbidden();
        }
        $this->assertFalse(FinanceVoucherResource::canDeleteAny());
    }

    public function test_admin_can_view_but_not_act_on_vouchers(): void
    {
        $admin = $this->user(User::ROLE_ADMIN);
        $voucher = $this->voucher($this->user(User::ROLE_FINANCE_MAKER), 'submitted');

        $this->actingAs($admin);
        Livewire::test(ViewFinanceVoucher::class, ['record' => $voucher->id])
            ->assertActionHidden('approve')->assertActionHidden('reject')->assertActionHidden('sign')->assertActionHidden('submit');
        $this->get('/admin/finance-vouchers/create')->assertForbidden();
    }

    public function test_dashboard_shows_finance_stats_only_to_finance_and_admin(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $this->voucher($maker, 'signed');
        $this->voucher($maker, 'rejected');

        $this->actingAs($this->user(User::ROLE_FINANCE_CHECKER));
        $this->assertTrue(FinanceStats::canView());
        Livewire::test(FinanceStats::class)->assertSee('Rp 1.000.000')->assertSee('Total pengajuan');

        $this->actingAs($this->user(User::ROLE_TECHNICIAN));
        $this->assertFalse(FinanceStats::canView());
    }

    public function test_users_with_voucher_history_cannot_be_deleted(): void
    {
        $maker = $this->user(User::ROLE_FINANCE_MAKER);
        $this->voucher($maker);
        $free = $this->user(User::ROLE_EDITOR);

        $this->actingAs($this->user(User::ROLE_ADMIN));
        Livewire::test(ManageUsers::class)
            ->assertActionHidden(TestAction::make('delete')->table($maker))
            ->assertActionVisible(TestAction::make('delete')->table($free));
    }
}
