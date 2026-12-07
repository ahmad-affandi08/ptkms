<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Dashboard as AccountingDashboard;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Models\User;
use App\Support\Access;
use App\Support\Biz;
use App\Support\Csv;
use App\Support\DocumentNumber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Kerapian keamanan dan performa dari audit: berkas karyawan, rumus CSV, tanggal WIB, kata sandi dan sesi, unggahan, buku besar, dan dasbor. */
class AuditFollowUpTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->app->register(HrServiceProvider::class);
        $this->app->register(InventoryServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    public function test_employee_documents_follow_the_sensitive_data_permission(): void
    {
        $employee = Employee::factory()->create();
        $employee->addMedia(UploadedFile::fake()->create('ktp.pdf', 10, 'application/pdf'))->toMediaCollection('documents');
        $media = $employee->getFirstMedia('documents');
        $plain = $this->user('', 'karyawan.lihat');
        $sensitive = $this->user('', 'karyawan.lihat', 'karyawan.data-sensitif');

        $this->actingAs($plain)->get(route('admin.hr.employees.show', $employee))->assertOk()->assertInertia(fn ($p) => $p->where('documents', []));
        $this->get(route('admin.hr.employees.documents.show', [$employee, $media->id]))->assertForbidden();

        $this->actingAs($sensitive)->get(route('admin.hr.employees.show', $employee))->assertInertia(fn ($p) => $p->has('documents', 1));
        $this->get(route('admin.hr.employees.documents.show', [$employee, $media->id]))->assertOk();
    }

    public function test_csv_cells_that_look_like_formulas_are_neutralised(): void
    {
        ob_start();
        Csv::download('uji.csv', 'Uji', null, ['Nama', 'Jumlah'], [['=HYPERLINK("http://x","klik")', -1200], ['+1+1', '-1.250,50'], ['@SUM(A1)', '12'], ['Budi', '=1+1']])->sendContent();
        $body = (string) ob_get_clean();

        $this->assertStringContainsString("'=HYPERLINK", $body);
        $this->assertStringContainsString("'+1+1", $body);
        $this->assertStringContainsString("'@SUM(A1)", $body);
        $this->assertStringContainsString("Budi;'=1+1", $body);
        $this->assertStringContainsString('-1.250,50', $body);
        $this->assertStringNotContainsString("'-1.250,50", $body, 'angka bertanda bukan rumus');
    }

    public function test_document_dates_and_numbers_follow_the_jakarta_calendar(): void
    {
        // 31 Des 2026 pukul 18.30 UTC = 1 Jan 2027 pukul 01.30 WIB.
        Carbon::setTestNow(Carbon::parse('2026-12-31 18:30:00', 'UTC'));

        config(['app.business_timezone' => 'Asia/Jakarta']);
        $this->assertSame('2027-01-01', Biz::today()->toDateString());
        $this->assertMatchesRegularExpression('#/I/2027$#', DocumentNumber::next('INV'));
        $this->assertSame('2026-12-31', today()->toDateString(), 'today() bawaan tetap UTC: itulah yang diperbaiki');

        config(['app.business_timezone' => 'UTC']);
        $this->assertSame('2026-12-31', Biz::today()->toDateString());
    }

    public function test_profile_password_and_email_changes_need_the_current_password_and_audit_trails(): void
    {
        $user = $this->user(Access::DIREKTUR);
        $user->forceFill(['password' => 'Lama-Sandi-1'])->save();
        $payload = ['name' => $user->name, 'email' => $user->email];
        $this->actingAs($user);

        $this->put(route('admin.profile.update'), [...$payload, 'password' => 'Baru-Sandi-2', 'password_confirmation' => 'Baru-Sandi-2'])->assertSessionHasErrors('current_password');
        $this->put(route('admin.profile.update'), [...$payload, 'email' => 'baru@example.test'])->assertSessionHasErrors('current_password');
        $this->put(route('admin.profile.update'), [...$payload, 'current_password' => 'Lama-Sandi-1', 'password' => 'pendek', 'password_confirmation' => 'pendek'])->assertSessionHasErrors('password');

        $this->put(route('admin.profile.update'), [...$payload, 'current_password' => 'Lama-Sandi-1', 'password' => 'Baru-Sandi-2', 'password_confirmation' => 'Baru-Sandi-2'])->assertSessionHasNoErrors();
        $this->assertTrue(password_verify('Baru-Sandi-2', (string) $user->fresh()->password));
        $this->assertTrue(Activity::where('log_name', 'akses')->where('event', 'password_changed')->where('subject_id', $user->id)->exists());
    }

    public function test_an_admin_password_reset_is_logged_and_old_sessions_stop_working(): void
    {
        $admin = $this->user(Access::DIREKTUR);
        $target = $this->user(Access::KARYAWAN);

        $this->actingAs($admin)->put(route('admin.system.users.update', $target->id), [
            'name' => $target->name, 'email' => $target->email, 'password' => 'Sandi-Baru-123', 'is_active' => true, 'roles' => [(string) $target->roles->first()->id],
        ])->assertSessionHasNoErrors();

        $log = Activity::where('log_name', 'akses')->where('event', 'password_reset')->where('subject_id', $target->id)->sole();
        $this->assertSame($admin->id, $log->causer_id);
        $this->assertStringNotContainsString('Sandi-Baru-123', json_encode($log->properties).$log->description);

        // Sesi lama membawa sidik kata sandi yang lama: ditolak dan diarahkan ke login.
        $this->flushSession();
        $this->actingAs($target->fresh())->withSession(['password_hash_web' => 'sidik-kata-sandi-lama'])->get(route('admin.dashboard'))->assertRedirect(route('admin.login'));
    }

    public function test_uploads_outside_the_allowlist_are_refused_even_with_an_innocent_mime(): void
    {
        $employee = Employee::factory()->create();

        $this->expectException(\Throwable::class);
        $employee->addMedia(UploadedFile::fake()->createWithContent('x.html', '%PDF-1.4 <script>alert(1)</script>'))->toMediaCollection('documents');
    }

    public function test_security_headers_are_sent_once(): void
    {
        $response = $this->get(route('admin.login'));

        foreach (['x-frame-options', 'x-content-type-options', 'referrer-policy'] as $header) {
            $this->assertCount(1, $response->headers->all($header), $header);
        }
    }

    public function test_the_ledger_is_sorted_in_sql_and_limited_to_twelve_months(): void
    {
        Chart::ensure();
        $cash = Account::where('code', '1000')->firstOrFail();
        $capital = Account::where('type', 'equity')->firstOrFail();
        $line = fn (int $account, float $debit, float $credit) => ['account' => $account, 'debit' => $debit, 'credit' => $credit];
        Journal::record(today()->subDays(2), 'Kedua', [$line($cash->id, 300, 0), $line($capital->id, 0, 300)]);
        Journal::record(today()->subDays(5), 'Pertama', [$line($cash->id, 100, 0), $line($capital->id, 0, 100)]);
        Journal::record(today()->subDays(5), 'Pertama lagi', [$line($cash->id, 0, 40), $line($capital->id, 40, 0)]);

        $ledger = Reports::ledger($cash, today()->subMonth(), today());
        $this->assertSame(['Pertama', 'Pertama lagi', 'Kedua'], array_map(fn ($r) => preg_replace('/^.*?: ?/', '', $r['journal']->description), $ledger['rows']));
        $this->assertSame([100.0, 60.0, 360.0], array_column($ledger['rows'], 'balance'));
        $this->assertSame(360.0, $ledger['closing']);

        $user = $this->user(Access::DIREKTUR);
        $page = $this->actingAs($user)->get(route('admin.accounting.general-ledger.index', ['account' => $cash->id, 'from' => today()->subYears(4)->toDateString(), 'to' => today()->toDateString()]));
        $page->assertOk()->assertInertia(fn ($p) => $p->where('notice', fn ($n) => is_string($n) && str_contains($n, '12 bulan'))
            ->where('range.from', today()->subYear()->addDay()->toDateString()));
    }

    public function test_accounting_dashboard_numbers_are_cached_and_cleared_by_a_new_journal(): void
    {
        Chart::ensure();
        Cache::put(AccountingDashboard::CACHE_KEY, 'basi', 60);
        Cache::put(AccountingDashboard::STATS_CACHE_KEY, 'basi', 60);
        $cash = Account::where('code', '1000')->firstOrFail();
        $capital = Account::where('type', 'equity')->firstOrFail();

        Journal::record(today(), 'Modal awal', [['account' => $cash->id, 'debit' => 500, 'credit' => 0], ['account' => $capital->id, 'debit' => 0, 'credit' => 500]]);

        $this->assertFalse(Cache::has(AccountingDashboard::CACHE_KEY));
        $this->assertFalse(Cache::has(AccountingDashboard::STATS_CACHE_KEY));

        $this->actingAs($this->user(Access::DIREKTUR))->get(route('admin.dashboard'))->assertOk();
        $this->assertTrue(Cache::has(AccountingDashboard::CACHE_KEY), 'dasbor menyimpan angka akuntansi 60 detik');
    }

    public function test_expiring_batches_are_counted_with_their_own_stock_only(): void
    {
        $user = $this->user(Access::GUDANG);
        $wh = Warehouse::firstOrCreate(['code' => 'GD1'], ['name' => 'Gudang Utama', 'is_default' => true]);
        $item = Item::create(['sku' => 'BT-1', 'name' => 'Reagen', 'tracking' => 'batch', 'sell_price' => 1, 'unit' => 'box']);
        $soon = today()->addDays(10);
        $withStock = StockBatch::create(['item_id' => $item->id, 'batch_no' => 'A', 'expiry_date' => $soon]);
        StockBatch::create(['item_id' => $item->id, 'batch_no' => 'B', 'expiry_date' => $soon]); // tanpa stok
        $emptied = StockBatch::create(['item_id' => $item->id, 'batch_no' => 'C', 'expiry_date' => $soon]);
        Stock::move($item, $wh->id, 5, 'receipt', $user, null, 100, $withStock->id);
        Stock::move($item, $wh->id, 3, 'receipt', $user, null, 100, $emptied->id);
        Stock::move($item, $wh->id, -3, 'adjustment', $user, null, null, $emptied->id);

        $stats = (new InventoryServiceProvider($this->app))->stats($user);

        $this->assertSame(1, $stats['Stok'][1]['value'], 'hanya batch A yang masih ada stoknya');
    }

    public function test_the_dashboard_grants_annual_leave_once_per_request(): void
    {
        $employee = Employee::factory()->create(['join_date' => today()->subYears(3)]);
        $type = LeaveType::where('code', 'ANNUAL')->firstOrFail();

        LeaveLedger::ensureGrantedOnce($employee);
        $granted = LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->where('kind', 'grant')->count();
        $this->assertGreaterThan(0, $granted);

        LeaveBalance::where('employee_id', $employee->id)->delete();
        LeaveLedger::ensureGrantedOnce($employee);
        $this->assertSame(0, LeaveBalance::where('employee_id', $employee->id)->count(), 'panggilan kedua pada permintaan yang sama dilewati');

        LeaveLedger::ensureGranted($employee);
        $this->assertGreaterThan(0, LeaveBalance::where('employee_id', $employee->id)->count(), 'ensureGranted langsung tetap bekerja');
    }
}
