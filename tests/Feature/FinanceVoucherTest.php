<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FinanceVoucherTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        $this->withoutVite(); // halaman baru belum ada di manifest build (koordinator yang membangun)
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function user(string $role): User
    {
        return $this->userWith($role, true);
    }

    private function voucher(User $maker, string $status = 'draft'): FinanceVoucher
    {
        return FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => $status]);
    }

    /** @return array<string, mixed> */
    private function payload(array $override = []): array
    {
        return [
            'pay_to' => 'PT Pemasok Alat', 'voucher_date' => today()->toDateString(),
            'items' => [['acc_no' => '5-1', 'account_name' => 'Sparepart', 'description' => 'PSU', 'amount' => 1500000], ['acc_no' => '5-2', 'account_name' => 'Ongkir', 'amount' => 250000.5]],
            ...$override,
        ];
    }

    public function test_only_finance_roles_and_admin_open_the_finance_menu(): void
    {
        foreach (['finance_maker', 'finance_checker', 'finance_signer', 'finance_viewer', 'admin'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/finance-vouchers')->assertOk();
        }
        foreach (['editor', 'service_admin', 'technician'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/finance-vouchers')->assertForbidden();
        }
    }

    public function test_maker_sees_only_own_vouchers_while_checker_sees_all(): void
    {
        $maker = $this->user('finance_maker');
        $mine = $this->voucher($maker);
        $other = $this->voucher($this->user('finance_maker'));

        $this->actingAs($maker)->get('/admin/finance-vouchers')->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/finance-vouchers/index')->where('sees_all', false)->has('table.data', 1)->where('table.data.0.id', $mine->id));
        $this->get("/admin/finance-vouchers/{$other->id}")->assertNotFound();
        $this->get("/admin/finance-vouchers/{$other->id}/qr/processed")->assertNotFound();

        $this->actingAs($this->user('finance_checker'))->get('/admin/finance-vouchers')->assertInertia(fn (Assert $page) => $page->where('sees_all', true)->has('table.data', 2));
    }

    public function test_the_visibility_scope_matches_the_viewer(): void
    {
        $maker = $this->user('finance_maker');
        $this->voucher($maker);
        $this->voucher($this->user('finance_maker'));

        $this->assertSame(1, FinanceVoucher::visibleTo($maker)->count());
        $this->assertSame(2, FinanceVoucher::visibleTo($this->user('finance_viewer'))->count());
    }

    public function test_maker_creates_voucher_and_total_comes_from_items(): void
    {
        $maker = $this->user('finance_maker');

        $this->actingAs($maker)->get('/admin/finance-vouchers/create')->assertInertia(fn (Assert $page) => $page->component('admin/accounting/finance-vouchers/form')->where('editing', false));
        $response = $this->post('/admin/finance-vouchers', $this->payload(['processed' => UploadedFile::fake()->image('maker.png')]));

        $voucher = FinanceVoucher::firstOrFail();
        $response->assertRedirect("/admin/finance-vouchers/{$voucher->id}")->assertSessionHas('success');
        $this->assertSame($maker->id, $voucher->maker_id);
        $this->assertSame('draft', $voucher->status);
        $this->assertSame('1750000.50', $voucher->total_amount);
        $this->assertCount(2, $voucher->items);
        $this->assertMatchesRegularExpression('/^VCH-\d{8}-\d{6}-\d{3}$/', $voucher->voucher_no);
        $this->assertNotNull($voucher->getFirstMedia('processed'));
        $this->get("/admin/finance-vouchers/{$voucher->id}/qr/processed")->assertOk();
    }

    public function test_voucher_needs_an_item_with_positive_amount_and_unique_number(): void
    {
        $maker = $this->user('finance_maker');
        $this->voucher($maker)->update(['voucher_no' => 'VCH-001']);
        $this->actingAs($maker);

        $this->post('/admin/finance-vouchers', $this->payload(['voucher_no' => 'VCH-001', 'items' => [['acc_no' => '1', 'account_name' => 'a', 'amount' => 0]]]))
            ->assertSessionHasErrors(['voucher_no', 'items.0.amount']);
        $this->post('/admin/finance-vouchers', $this->payload(['items' => []]))->assertSessionHasErrors(['items']);
        $this->post('/admin/finance-vouchers', $this->payload(['processed' => UploadedFile::fake()->create('x.exe', 10, 'application/x-msdownload')]))->assertSessionHasErrors(['processed']);
        $this->assertSame(1, FinanceVoucher::count());
    }

    public function test_only_voucher_makers_can_create(): void
    {
        foreach (['finance_checker', 'finance_signer', 'finance_viewer'] as $role) {
            $this->actingAs($this->user($role))->get('/admin/finance-vouchers/create')->assertForbidden();
            $this->post('/admin/finance-vouchers', $this->payload())->assertForbidden();
        }
        $this->assertSame(0, FinanceVoucher::count());
    }

    public function test_full_approval_flow_is_logged_and_files_are_kept_privately(): void
    {
        $maker = $this->user('finance_maker');
        $checker = $this->user('finance_checker');
        $signer = $this->user('finance_signer');
        $voucher = $this->voucher($maker);

        $this->actingAs($maker)->post("/admin/finance-vouchers/{$voucher->id}/submit")->assertSessionHas('success');
        $this->assertSame('submitted', $voucher->fresh()->status);

        $this->actingAs($checker)->post("/admin/finance-vouchers/{$voucher->id}/approve", ['qr' => UploadedFile::fake()->image('checker.png')])->assertSessionHas('success');
        $this->assertSame('approved', $voucher->fresh()->status);
        $this->assertSame($checker->id, $voucher->fresh()->checker_id);

        $this->actingAs($signer)->post("/admin/finance-vouchers/{$voucher->id}/sign", ['qr' => UploadedFile::fake()->image('signer.png')])->assertSessionHas('success');

        $voucher->refresh();
        $this->assertSame('signed', $voucher->status);
        $this->assertSame($signer->id, $voucher->signer_id);
        $this->assertNotNull($voucher->signed_at);
        $this->assertSame(['sign', 'approve', 'submit'], $voucher->logs->pluck('action')->all());
        $this->assertSame('local', $voucher->getFirstMedia('received')->disk);
        $this->assertNotNull($voucher->getFirstMedia('approved'));

        $this->get("/admin/finance-vouchers/{$voucher->id}")->assertInertia(fn (Assert $page) => $page
            ->component('admin/accounting/finance-vouchers/show')->where('voucher.status', 'signed')->has('voucher.logs', 3)->where('voucher.files.2.name', 'signer.png'));
    }

    public function test_each_step_is_only_available_to_its_role_and_status(): void
    {
        $maker = $this->user('finance_maker');
        $checker = $this->user('finance_checker');
        $signer = $this->user('finance_signer');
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
        $this->assertFalse($draft->canSubmitBy($this->user('finance_maker')), 'maker lain tidak boleh mengajukan voucher orang lain');

        $this->expectException(DomainException::class);
        $draft->approve($checker);
    }

    public function test_actions_out_of_turn_or_out_of_role_are_refused(): void
    {
        $maker = $this->user('finance_maker');
        $draft = $this->voucher($maker);
        $submitted = $this->voucher($maker, 'submitted');

        // Signer tidak bisa menandatangani yang baru diajukan; maker tidak menyetujui miliknya; checker tidak mengajukan.
        $this->actingAs($this->user('finance_signer'))->post("/admin/finance-vouchers/{$submitted->id}/sign", ['qr' => UploadedFile::fake()->image('x.png')])->assertForbidden();
        $this->actingAs($maker)->post("/admin/finance-vouchers/{$submitted->id}/approve")->assertForbidden();
        $this->post("/admin/finance-vouchers/{$submitted->id}/reject", ['note' => 'x'])->assertForbidden();
        $this->actingAs($this->user('finance_checker'))->post("/admin/finance-vouchers/{$draft->id}/submit")->assertForbidden();
        $this->post("/admin/finance-vouchers/{$draft->id}/approve")->assertForbidden();
        $this->assertSame(['draft', 'submitted'], [$draft->fresh()->status, $submitted->fresh()->status]);
    }

    public function test_signing_straight_from_submitted_is_refused_by_the_model(): void
    {
        $voucher = $this->voucher($this->user('finance_maker'), 'submitted');

        $this->expectException(DomainException::class);
        $voucher->sign($this->user('finance_signer'), UploadedFile::fake()->image('x.png'));
    }

    public function test_signing_needs_a_qr_file(): void
    {
        $voucher = $this->voucher($this->user('finance_maker'), 'approved');

        $this->actingAs($this->user('finance_signer'))->post("/admin/finance-vouchers/{$voucher->id}/sign")->assertSessionHasErrors('qr');
        $this->assertSame('approved', $voucher->fresh()->status);
    }

    public function test_rejection_needs_a_reason_then_maker_can_fix_and_resubmit(): void
    {
        $maker = $this->user('finance_maker');
        $checker = $this->user('finance_checker');
        $voucher = $this->voucher($maker, 'submitted');

        $this->actingAs($checker)->post("/admin/finance-vouchers/{$voucher->id}/reject", ['note' => ''])->assertSessionHasErrors('note');
        $this->post("/admin/finance-vouchers/{$voucher->id}/reject", ['note' => 'Nominal tidak sesuai invoice'])->assertSessionHas('success');

        $voucher->refresh();
        $this->assertSame('rejected', $voucher->status);
        $this->assertSame('Nominal tidak sesuai invoice', $voucher->logs()->first()->note);

        $item = $voucher->items()->firstOrFail();
        $this->actingAs($maker)->get("/admin/finance-vouchers/{$voucher->id}/edit")->assertInertia(fn (Assert $page) => $page->component('admin/accounting/finance-vouchers/form')->where('editing', true)->where('voucher.items.0.id', $item->id));
        $this->put("/admin/finance-vouchers/{$voucher->id}", $this->payload(['pay_to' => 'PT Pemasok Benar', 'items' => [['id' => $item->id, 'acc_no' => '5-1', 'account_name' => 'Servis', 'amount' => 700000], ['acc_no' => '5-9', 'account_name' => 'Baru', 'amount' => 300000]]]))
            ->assertRedirect("/admin/finance-vouchers/{$voucher->id}");

        $voucher->refresh();
        $this->assertSame('PT Pemasok Benar', $voucher->pay_to);
        $this->assertSame('1000000.00', $voucher->total_amount);
        $this->assertSame($item->id, $voucher->items()->orderBy('id')->first()->id, 'baris berid diperbarui, bukan dibuat ulang');
        $this->assertSame(2, $voucher->items()->count());

        $this->post("/admin/finance-vouchers/{$voucher->id}/submit")->assertSessionHas('success');
        $this->assertSame('submitted', $voucher->fresh()->status);
    }

    public function test_maker_cannot_edit_after_submitting_and_nobody_can_delete(): void
    {
        $maker = $this->user('finance_maker');
        $voucher = $this->voucher($maker, 'submitted');

        $this->actingAs($maker)->get("/admin/finance-vouchers/{$voucher->id}/edit")->assertForbidden();
        $this->put("/admin/finance-vouchers/{$voucher->id}", $this->payload())->assertForbidden();
        $this->get("/admin/finance-vouchers/{$voucher->id}")->assertOk();

        foreach (['admin', 'finance_checker'] as $role) {
            $this->actingAs($this->user($role))->get("/admin/finance-vouchers/{$voucher->id}/edit")->assertForbidden();
        }
        $this->delete("/admin/finance-vouchers/{$voucher->id}")->assertStatus(405);
    }

    public function test_view_all_permission_alone_can_look_but_not_act_on_vouchers(): void
    {
        $viewer = $this->user('finance_viewer');
        $voucher = $this->voucher($this->user('finance_maker'), 'submitted');

        $this->actingAs($viewer)->get("/admin/finance-vouchers/{$voucher->id}")->assertInertia(fn (Assert $page) => $page
            ->where('can', ['edit' => false, 'submit' => false, 'review' => false, 'sign' => false]));
        foreach (['approve', 'reject', 'sign', 'submit'] as $action) {
            $this->post("/admin/finance-vouchers/{$voucher->id}/$action")->assertForbidden();
        }
        $this->get('/admin/finance-vouchers/create')->assertForbidden();
    }

    public function test_dashboard_shows_finance_stats_only_to_finance_and_admin(): void
    {
        $maker = $this->user('finance_maker');
        $this->voucher($maker, 'signed');
        $this->voucher($maker, 'rejected');
        $provider = $this->app->getProvider(AccountingServiceProvider::class);

        $cards = collect($provider->stats($this->user('finance_checker'))['Voucher pembayaran'])->pluck('value', 'label');
        $this->assertSame('Rp 1.000.000', $cards['Total pengeluaran']);
        $this->assertSame(2, $cards['Total pengajuan']);
        $this->assertSame(1, $cards['Ditolak']);

        $this->assertSame([], $provider->stats($this->user('technician')));
    }
}
