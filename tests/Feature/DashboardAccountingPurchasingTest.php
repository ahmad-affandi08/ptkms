<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Accounting\AccountingServiceProvider;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Accounting\Support\AccountingSettings;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Accounting\Support\Reports;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Models\User;
use App\Support\Access;
use App\Support\Aging;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Isi dasbor dari domain Akuntansi dan Pembelian: bentuk keluaran, izin, dan kecocokan angka dengan laporan. */
class DashboardAccountingPurchasingTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    private AccountingServiceProvider $accounting;

    private PurchasingServiceProvider $purchasing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->accounting = new AccountingServiceProvider($this->app);
        $this->purchasing = new PurchasingServiceProvider($this->app);
        $this->app->register(AccountingServiceProvider::class);
        $this->app->register(PurchasingServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
        Chart::ensure();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    private function journal(string $date, string $account, float $debit, float $credit): void
    {
        Journal::record(now()->parse($date), 'Uji dasbor', [
            ['account' => AccountingSettings::account('bank'), 'debit' => $debit, 'credit' => $credit],
            ['account' => Account::where('code', $account)->firstOrFail(), 'debit' => $credit, 'credit' => $debit],
        ], ['kind' => 'manual']);
    }

    private function bill(Supplier $supplier, float $amount, string $no, int $dueInDays, string $status = 'open'): SupplierBill
    {
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => $no]);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => $amount, 'tax_rate' => 0]);
        $bill->refresh()->post($this->user(Access::KEUANGAN));

        return tap($bill->refresh())->update(['due_date' => today()->addDays($dueInDays), 'status' => $status]);
    }

    public function test_accounting_dashboard_has_the_documented_shape_even_with_empty_books(): void
    {
        $dash = $this->accounting->dashboard($this->user(Access::DIREKTUR));

        $this->assertSame(['Kas dan bank', 'Pendapatan bulan ini', 'Laba (rugi) bersih bulan ini'], array_column($dash['kpis'], 'label'));
        $this->assertSame([1, 2, 5], array_column($dash['kpis'], 'priority'));
        $this->assertSame('Rp 0', $dash['kpis'][0]['value']);

        $chart = $dash['charts'][0];
        $this->assertSame(['pendapatan-biaya', 'line', 'bulan', true], [$chart['key'], $chart['type'], $chart['x'], $chart['money']]);
        $this->assertSame(['green', 'red'], array_column($chart['series'], 'color'));
        $this->assertCount(6, $chart['data']);
        $this->assertSame(['bulan' => ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'][today()->month - 1], 'pendapatan' => 0.0, 'biaya' => 0.0], $chart['data'][5]);
        $this->assertArrayNotHasKey('tasks', $dash);
    }

    public function test_kpis_and_chart_match_the_reports(): void
    {
        $this->journal(today()->toDateString(), '4000', 1000000, 0); // kas masuk, penjualan 1.000.000
        $this->journal(today()->toDateString(), '6100', 0, 300000); // sewa 300.000 dibayar dari bank
        $this->journal(today()->startOfMonth()->subMonth()->toDateString(), '4000', 500000, 0);
        $this->journal(today()->startOfMonth()->subMonths(8)->toDateString(), '4000', 600000, 0); // di luar enam bulan

        $dash = $this->accounting->dashboard($this->user(Access::DIREKTUR));
        $month = Reports::incomeStatement(today()->startOfMonth(), today());
        $kpi = collect($dash['kpis'])->keyBy('label');

        $this->assertSame(1000000.0, (float) collect($month['revenue'])->sum('amount'));
        $this->assertSame('Rp 1.000.000', $kpi['Pendapatan bulan ini']['value']);
        $this->assertSame('+100% dibanding bulan lalu', $kpi['Pendapatan bulan ini']['hint']);
        $this->assertSame(Money::rp($month['net']), $kpi['Laba (rugi) bersih bulan ini']['value']);
        $this->assertSame('good', $kpi['Laba (rugi) bersih bulan ini']['tone']);
        $this->assertSame('Rp 1.800.000', $kpi['Kas dan bank']['value']); // 1.000.000 - 300.000 + 500.000 + 600.000

        $data = $dash['charts'][0]['data'];
        $this->assertSame([1000000.0, 300000.0], [$data[5]['pendapatan'], $data[5]['biaya']]);
        $this->assertSame(500000.0, $data[4]['pendapatan']);
        $this->assertSame(0.0, array_sum(array_column(array_slice($data, 0, 4), 'pendapatan')));
    }

    public function test_voucher_tasks_follow_status_and_separation_of_duties(): void
    {
        $maker = $this->user(Access::KEUANGAN);
        $manager = $this->user(Access::MANAJER);
        $submitted = FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => 'submitted']);
        FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => 'approved', 'checker_id' => $manager->id]);
        FinanceVoucher::factory()->withItem()->create(['maker_id' => $maker->id, 'status' => 'draft']);

        $tasks = fn (User $u) => collect($this->accounting->dashboard($u)['tasks'] ?? [])->pluck('count', 'label')->all();

        $this->assertSame(['Voucher menunggu pemeriksaan Anda' => 1], $tasks($manager)); // pemeriksa vouchernya sendiri tidak punya izin tanda tangan
        $this->assertSame([], $tasks($maker)); // pembuat tidak memeriksa vouchernya sendiri
        $this->assertSame(['Voucher menunggu pemeriksaan Anda' => 1, 'Voucher menunggu tanda tangan Anda' => 1], $tasks($this->user(Access::DIREKTUR)));
        $this->assertSame($submitted->id, FinanceVoucher::where('status', 'submitted')->value('id'));
    }

    public function test_purchasing_dashboard_has_the_documented_shape(): void
    {
        $supplier = Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30]);
        $keuangan = $this->user(Access::KEUANGAN);
        $this->bill($supplier, 1000000, 'F-1', 10); // belum jatuh tempo
        $this->bill($supplier, 2000000, 'F-2', -5); // 1-30
        $this->bill($supplier, 3000000, 'F-3', -45); // 31-60
        $this->bill($supplier, 4000000, 'F-4', -75); // 61-90
        $this->bill($supplier, 5000000, 'F-5', -120); // > 90
        $this->bill($supplier, 600000, 'F-6', 3, 'hold');
        SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $keuangan->id, 'status' => 'pending']);
        $warehouse = Warehouse::create(['name' => 'Gudang Utama', 'code' => 'GU', 'is_default' => true]);
        PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'created_by' => $keuangan->id, 'status' => 'pending_approval']);
        PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $warehouse->id, 'created_by' => $keuangan->id, 'status' => 'approved', 'expected_date' => today()->subDays(3)]);

        $dash = $this->purchasing->dashboard($this->user(Access::DIREKTUR));

        $kpi = $dash['kpis'][0];
        $this->assertSame(['Utang usaha', 'Rp 15.600.000', '6 tagihan, 4 lewat jatuh tempo', 'bad', 4], [$kpi['label'], $kpi['value'], $kpi['hint'], $kpi['tone'], $kpi['priority']]);

        $chart = $dash['charts'][0];
        $this->assertSame(['umur-utang', 'stacked', 'kelompok', true], [$chart['key'], $chart['type'], $chart['x'], $chart['money']]);
        $this->assertSame(array_values(Aging::BUCKETS), array_column($chart['data'], 'kelompok'));
        $this->assertSame([1600000.0, 2000000.0, 3000000.0, 4000000.0, 5000000.0], array_column($chart['data'], 'utang'));
        $this->assertSame('orange', $chart['series'][0]['color']);

        $this->assertSame([
            'Pesanan pembelian menunggu persetujuan Anda' => 1, 'Pesanan lewat tanggal harapan, barang belum datang' => 1,
            'Tagihan pemasok ditahan (selisih harga)' => 1, 'Pembayaran pemasok menunggu persetujuan Anda' => 1, 'Tagihan pemasok lewat jatuh tempo' => 4,
        ], collect($dash['tasks'])->pluck('count', 'label')->all());

        $table = $dash['tables'][0];
        $this->assertSame(['number', 'supplier', 'due_date', 'outstanding'], array_column($table['columns'], 'key'));
        $this->assertCount(5, $table['rows']);
        $this->assertSame(5000000.0, $table['rows'][0]['outstanding']); // paling terlambat lebih dulu
        $this->assertArrayHasKey('url', $table['rows'][0]);

        // Pembuat pembayaran dan pesanan tidak bisa menyetujuinya sendiri; Gudang tidak punya izin utang.
        $this->assertArrayNotHasKey('Pembayaran pemasok menunggu persetujuan Anda', collect($this->purchasing->dashboard($keuangan)['tasks'])->pluck('count', 'label')->all());
        $this->assertArrayNotHasKey('kpis', $this->purchasing->dashboard($this->user(Access::GUDANG)));
    }

    public function test_users_without_permissions_get_nothing(): void
    {
        foreach ([Access::SALES, Access::TEKNISI, Access::KARYAWAN] as $role) {
            $user = $this->user($role);
            $this->assertSame([], $this->accounting->dashboard($user), $role);
            $this->assertSame([], $this->purchasing->dashboard($user), $role);
        }
    }
}
