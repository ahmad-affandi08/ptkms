<?php

namespace Tests\Feature;

use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Ledger;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar admin Akuntansi (jurnal, bagan akun, laporan, aturan) lewat HTTP. Aturan akuntansinya diuji di AccountingTest. */
class AccountingScreensTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // halaman baru belum ada di manifest build (koordinator yang membangun)
        $this->app->register(AccountingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function acc(string $key): Account
    {
        return AccountingSettings::account($key);
    }

    private function journal(float $amount = 100, string $description = 'Modal awal'): Journal
    {
        return Journal::record(today(), $description, [['account' => $this->acc('bank'), 'debit' => $amount], ['account' => Account::where('code', '3000')->firstOrFail(), 'credit' => $amount]], ['kind' => 'manual']);
    }

    public function test_every_accounting_screen_opens(): void
    {
        $journal = $this->journal();
        $this->actingAs($this->user(Access::DIREKTUR));

        foreach ([
            'journals' => 'journals/index', "journals/{$journal->id}" => 'journals/show', 'journals/create' => 'journals/form', 'accounts' => 'accounts/index',
            'general-ledger' => 'general-ledger/index', 'trial-balance' => 'trial-balance/index', 'income-statement' => 'income-statement/index',
            'balance-sheet' => 'balance-sheet/index', 'reconciliation' => 'reconciliation/index', 'accounting-settings' => 'settings/edit',
            'finance-vouchers' => 'finance-vouchers/index', 'finance-vouchers/create' => 'finance-vouchers/form',
        ] as $path => $component) {
            $this->get("/admin/$path")->assertOk()->assertInertia(fn (Assert $page) => $page->component("admin/accounting/$component"));
        }

        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('sections', fn ($s) => collect($s)->pluck('title')->contains('Keuangan bulan ini')));
        $this->get('/admin')->assertInertia(fn (Assert $page) => $page->where('admin.nav', fn ($nav) => collect($nav)->pluck('group')->contains('Keuangan & Akuntansi') && ! collect($nav)->pluck('group')->contains('Keuangan')));
    }

    public function test_access_follows_the_accounting_permissions(): void
    {
        $journal = $this->journal();
        $reads = ['journals', "journals/{$journal->id}", 'accounts', 'general-ledger', 'trial-balance', 'income-statement', 'balance-sheet', 'reconciliation'];

        // Penjualan tidak punya izin akuntansi apa pun.
        $this->actingAs($this->user(Access::SALES));
        foreach ([...$reads, 'journals/create', 'accounting-settings'] as $path) {
            $this->get("/admin/$path")->assertForbidden();
        }

        // Manajer hanya melihat; keuangan boleh jurnal tetapi tidak mengatur; hanya pengaturan membuka aturan, impor, dan penjurnalan ulang.
        $this->actingAs($this->user(Access::MANAJER));
        foreach ($reads as $path) {
            $this->get("/admin/$path")->assertOk();
        }
        $this->get('/admin/journals/create')->assertForbidden();
        $this->post('/admin/journals/'.$journal->id.'/reverse', ['reason' => 'x'])->assertForbidden();

        $this->actingAs($this->user(Access::KEUANGAN))->get('/admin/journals/create')->assertOk();
        $this->get('/admin/accounting-settings')->assertForbidden();
        $this->post('/admin/accounts', ['code' => '9', 'name' => 'x', 'type' => 'asset'])->assertForbidden();
        $this->post('/admin/accounts/import', ['list' => '1;x;aset'])->assertForbidden();
        $this->post('/admin/reconciliation/backfill')->assertForbidden();
        $this->assertSame(1, Journal::count());
    }

    public function test_accounts_are_managed_and_a_used_account_only_gets_deactivated(): void
    {
        $this->actingAs($this->user(Access::KEUANGAN, 'akuntansi.pengaturan'));
        $this->post('/admin/accounts', ['code' => '7-100', 'name' => 'Beban Bunga', 'type' => 'expense', 'is_bank' => false, 'is_active' => true])->assertSessionHas('success');
        $this->post('/admin/accounts', ['code' => '7-100', 'name' => 'Dobel', 'type' => 'expense'])->assertSessionHasErrors('code');
        $this->post('/admin/accounts', ['code' => 'bad code!', 'name' => 'x', 'type' => 'asset'])->assertSessionHasErrors('code');
        $this->post('/admin/accounts', ['code' => '7-101', 'name' => 'x', 'type' => 'unknown'])->assertSessionHasErrors('type');

        $free = Account::where('code', '7-100')->firstOrFail();
        $this->put("/admin/accounts/{$free->id}", ['code' => '7-100', 'name' => 'Beban Bunga Bank', 'type' => 'asset', 'is_active' => true])->assertSessionHas('success');
        $this->assertSame(['Beban Bunga Bank', 'asset'], [$free->fresh()->name, $free->fresh()->type]);
        $this->delete("/admin/accounts/{$free->id}")->assertSessionHas('success');
        $this->assertNull(Account::where('code', '7-100')->first());

        $this->journal();
        $used = $this->acc('bank');
        $this->put("/admin/accounts/{$used->id}", ['code' => $used->code, 'name' => $used->name, 'type' => 'expense', 'is_active' => false])->assertSessionHas('success');
        $this->assertSame(['asset', false], [$used->fresh()->type, $used->fresh()->is_active], 'jenis dikunci, tetapi bisa dinonaktifkan');
        $this->delete("/admin/accounts/{$used->id}")->assertSessionHas('error');
        $this->assertNotNull($used->fresh());

        $this->get('/admin/accounts?filters[type]=asset')->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->every(fn ($r) => $r['type'] === 'asset') && count($rows) > 0));
    }

    public function test_the_account_import_skips_known_codes_and_unknown_types(): void
    {
        $count = Account::count();
        $this->actingAs($this->user(Access::KEUANGAN, 'akuntansi.pengaturan'));

        $this->post('/admin/accounts/import', ['list' => "1-1500;Bank BCA;aset;kas\n6100;Sewa;beban\n9-9999;Lain;entah\n7-1000;Beban Bunga;beban"])->assertSessionHas('warning');
        $this->post('/admin/accounts/import', ['list' => ''])->assertSessionHasErrors('list');

        $this->assertSame('asset', Account::where('code', '1-1500')->value('type'));
        $this->assertTrue((bool) Account::where('code', '1-1500')->value('is_bank'));
        $this->assertSame('expense', Account::where('code', '7-1000')->value('type'));
        $this->assertNull(Account::where('code', '9-9999')->first(), 'jenis tidak dikenal dilewati');
        $this->assertSame($count + 2, Account::count());
    }

    public function test_a_manual_journal_is_validated_and_reversed_with_a_new_journal(): void
    {
        $finance = $this->user(Access::KEUANGAN);
        $this->actingAs($finance);
        $bank = $this->acc('bank');
        $capital = Account::where('code', '3000')->firstOrFail();
        $lines = fn (int $credit) => [['account_id' => $bank->id, 'debit' => 100, 'credit' => 0], ['account_id' => $capital->id, 'debit' => 0, 'credit' => $credit]];

        // Tidak seimbang: Journal::record menolaknya dan kembali sebagai notifikasi galat.
        $this->post('/admin/journals', ['date' => today()->toDateString(), 'description' => 'Salah', 'lines' => $lines(90)])->assertSessionHas('error');
        $this->post('/admin/journals', ['date' => today()->toDateString(), 'description' => 'Satu baris', 'lines' => [['account_id' => $bank->id, 'debit' => 1]]])->assertSessionHasErrors('lines');
        $this->post('/admin/journals', ['date' => '', 'description' => '', 'lines' => $lines(100)])->assertSessionHasErrors(['date', 'description']);
        $this->assertSame(0, Journal::count());

        $this->post('/admin/journals', ['date' => today()->toDateString(), 'description' => 'Modal awal', 'lines' => $lines(100)])->assertSessionHas('success');
        $journal = Journal::firstOrFail();
        $this->assertSame(['manual', $finance->id], [$journal->kind, $journal->created_by]);

        $this->get("/admin/journals/{$journal->id}")->assertInertia(fn (Assert $page) => $page->component('admin/accounting/journals/show')->where('can_reverse', true)->has('journal.lines', 2));
        $this->post("/admin/journals/{$journal->id}/reverse", ['reason' => ''])->assertSessionHasErrors('reason');
        $this->post("/admin/journals/{$journal->id}/reverse", ['reason' => 'salah akun'])->assertSessionHas('success');
        $this->assertSame(2, Journal::count());
        $this->assertSame(0.0, Reports::balance($bank));
        $this->assertTrue($journal->fresh()->isReversed());

        $this->post("/admin/journals/{$journal->id}/reverse", ['reason' => 'lagi'])->assertSessionHas('error');
        $this->assertSame(2, Journal::count());
        $this->get("/admin/journals/{$journal->id}")->assertInertia(fn (Assert $page) => $page->where('can_reverse', false));
    }

    public function test_a_document_journal_cannot_be_reversed_by_hand(): void
    {
        $customer = Customer::create(['name' => 'RS Lama']);
        $invoice = Invoice::create(['customer_id' => $customer->id, 'invoice_date' => today(), 'due_date' => today(), 'total' => 50, 'subtotal' => 50, 'status' => 'issued']);
        $journal = Journal::where('source_type', $invoice->getMorphClass())->first() ?? Ledger::invoice($invoice);

        $this->actingAs($this->user(Access::KEUANGAN))->post("/admin/journals/{$journal->id}/reverse", ['reason' => 'coba'])->assertSessionHas('error');
        $this->assertSame(1, Journal::count());
    }

    public function test_the_journal_list_filters_and_searches(): void
    {
        $manual = $this->journal(100, 'Setoran modal');
        Journal::record(today(), 'Faktur otomatis', [['account' => $this->acc('bank'), 'debit' => 5], ['account' => $this->acc('revenue'), 'credit' => 5]]);
        $this->actingAs($this->user(Access::DIREKTUR));

        $ids = fn (string $query) => collect($this->get("/admin/journals$query")->viewData('page')['props']['table']['data'])->pluck('id')->all();
        $this->assertCount(2, $ids(''));
        $this->assertSame([$manual->id], $ids('?filters[kind]=manual'));
        $this->assertSame([$manual->id], $ids('?search=Setoran'));
        $this->assertSame([], $ids('?filters[date_to]='.today()->subDay()->toDateString()));
    }

    public function test_the_reports_show_the_ledger_figures_and_download_as_csv(): void
    {
        $this->journal(1000);
        $this->actingAs($this->user(Access::DIREKTUR));
        $bank = $this->acc('bank');

        $this->get('/admin/trial-balance')->assertInertia(fn (Assert $page) => $page->where('balanced', true)->where('totals.closing_debit', 1000)->has('rows', 2));
        $this->get('/admin/general-ledger')->assertInertia(fn (Assert $page) => $page->where('ledger', null));
        $this->get("/admin/general-ledger?account={$bank->id}")->assertInertia(fn (Assert $page) => $page->where('ledger.closing', 1000)->has('ledger.rows', 1)->where('account.normal', 'debit'));
        $this->get('/admin/balance-sheet')->assertInertia(fn (Assert $page) => $page->where('totals.assets', 1000)->where('totals.liabilities_equities', 1000)->where('difference', 0));
        $this->get('/admin/income-statement?from=bukan-tanggal')->assertOk()->assertInertia(fn (Assert $page) => $page->where('empty', true)->where('range.from', today()->startOfMonth()->toDateString()));
        $this->get('/admin/trial-balance?from='.today()->addDay()->toDateString().'&to='.today()->addDays(2)->toDateString())->assertInertia(fn (Assert $page) => $page->has('rows', 2), 'saldo awal tetap muncul di periode kosong');

        foreach (['trial-balance', 'income-statement', 'balance-sheet', 'reconciliation', "general-ledger?account={$bank->id}"] as $path) {
            $response = $this->get('/admin/'.$path.(str_contains($path, '?') ? '&' : '?').'csv=1');
            $response->assertOk()->assertDownload();
            $this->assertStringStartsWith("\xEF\xBB\xBF", $response->streamedContent(), $path);
        }
        $csv = $this->get('/admin/trial-balance?csv=1');
        $this->assertStringContainsString('Kode;Akun;', $csv->streamedContent());
    }

    public function test_the_reconciliation_flags_unjournaled_documents_and_backfills_them(): void
    {
        $customer = Customer::create(['name' => 'RS Lama']);
        Invoice::create(['customer_id' => $customer->id, 'invoice_date' => today(), 'due_date' => today(), 'total' => 999, 'subtotal' => 999, 'status' => 'issued']);
        $this->actingAs($this->user(Access::DIREKTUR));

        $this->get('/admin/reconciliation')->assertInertia(fn (Assert $page) => $page->where('pending', ['Faktur penjualan' => 1])->where('checks.0.difference', fn ($d) => abs($d + 999) < 0.01));
        $this->post('/admin/reconciliation/backfill')->assertSessionHas('success');
        $this->assertSame(1, Journal::where('source_key', 'like', 'invoice:%')->count());
        $this->get('/admin/reconciliation')->assertInertia(fn (Assert $page) => $page->where('pending', [])->where('checks.0.difference', 0));
        $this->post('/admin/reconciliation/backfill')->assertSessionHas('success');
    }

    public function test_the_accounting_rules_are_saved_and_a_closed_period_refuses_journals(): void
    {
        $this->actingAs($this->user(Access::DIREKTUR));
        $values = $this->get('/admin/accounting-settings')->viewData('page')['props']['values'];
        $this->assertSame('1100', $values['bank']);

        $this->put('/admin/accounting-settings', [...$values, 'bank' => '9999'])->assertSessionHasErrors('bank');
        $this->put('/admin/accounting-settings', [...$values, 'locked_until' => today()->toDateString(), 'start_date' => today()->startOfYear()->toDateString()])->assertSessionHas('success');

        $this->assertSame(today()->toDateString(), AccountingSettings::lockedUntil()->toDateString());
        $this->assertSame('1100', Setting::get('accounting')['bank']);
        $this->post('/admin/journals', ['date' => today()->toDateString(), 'description' => 'Terlambat', 'lines' => [['account_id' => $this->acc('cash')->id, 'debit' => 1], ['account_id' => $this->acc('revenue')->id, 'credit' => 1]]])->assertSessionHas('error');
        $this->assertSame(0, Journal::count());
    }

    public function test_the_dashboard_cards_show_this_months_figures_to_those_who_may_view_accounting(): void
    {
        $this->journal(1000);
        $provider = $this->app->getProvider(AccountingServiceProvider::class);

        $cards = collect($provider->stats($this->user(Access::MANAJER))['Keuangan bulan ini'])->pluck('value', 'label');
        $this->assertSame('Rp 1.000', $cards['Kas dan bank']);
        $this->assertSame([], $provider->stats($this->user(Access::SALES)));
    }
}
