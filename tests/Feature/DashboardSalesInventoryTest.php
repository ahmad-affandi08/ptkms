<?php

namespace Tests\Feature;

use App\Admin\DomainProvider;
use App\Admin\Registry;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\SalesServiceProvider;
use App\Models\User;
use App\Support\Access;
use App\Support\Money;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Isi dasbor domain Penjualan dan Stok: bentuk keluaran, izin, dan cakupan baris. */
class DashboardSalesInventoryTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(SalesServiceProvider::class);
        $this->app->register(InventoryServiceProvider::class);
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    /** @return array{User, User} dua Sales; masing-masing punya prospek, penawaran, pesanan, dan faktur sendiri */
    private function sales(): array
    {
        [$a, $b] = [$this->user(Access::SALES), $this->user(Access::SALES)];
        foreach ([[$a, 5_000_000, 'proposal', 750_000, -10], [$b, 3_000_000, 'negotiation', 2_000_000, 20]] as [$owner, $amount, $stage, $due, $dueDays]) {
            $customer = Customer::create(['name' => 'RS '.$owner->id, 'owner_id' => $owner->id, 'status' => 'active']);
            Opportunity::create(['customer_id' => $customer->id, 'owner_id' => $owner->id, 'title' => 'Alat', 'amount' => $amount, 'stage' => $stage]);
            Quotation::create(['customer_id' => $customer->id, 'owner_id' => $owner->id]);
            $order = SalesOrder::create(['customer_id' => $customer->id, 'owner_id' => $owner->id, 'status' => 'confirmed']);
            $invoice = Invoice::create(['sales_order_id' => $order->id, 'customer_id' => $customer->id, 'invoice_date' => today()->subDays(30), 'due_date' => today()->addDays($dueDays), 'total' => $due + 250_000, 'paid_total' => 250_000]);
            $invoice->payments()->create(['paid_on' => today(), 'amount' => 250_000, 'method' => 'cash']);
        }
        Opportunity::create(['customer_id' => Customer::first()->id, 'owner_id' => $a->id, 'title' => 'Menang', 'amount' => 2_000_000, 'stage' => 'won']);

        return [$a, $b];
    }

    /** @return array<string, list<array<string, mixed>>> */
    private function dash(DomainProvider $provider, User $user): array
    {
        return $provider->dashboard($user) + ['kpis' => [], 'tasks' => [], 'charts' => [], 'tables' => []];
    }

    /**
     * @param  array<string, list<array<string, mixed>>>  $dash
     * @return array<string, mixed>
     */
    private function chart(array $dash, string $key): array
    {
        return collect($dash['charts'])->firstWhere('key', $key) ?? $this->fail("Grafik $key tidak ada.");
    }

    public function test_director_gets_every_sales_widget_in_the_documented_shape(): void
    {
        $this->sales();
        $dash = $this->dash(new SalesServiceProvider($this->app), $this->user(Access::DIREKTUR));

        $kpis = collect($dash['kpis'])->keyBy('label');
        $this->assertSame(Money::rp(8_000_000), $kpis['Pipeline berjalan']['value']);
        $this->assertSame('2 prospek', $kpis['Pipeline berjalan']['hint']);
        $this->assertSame(10, $kpis['Pipeline berjalan']['priority']);
        $this->assertSame(Money::rp(2_750_000), $kpis['Piutang belum lunas']['value']);
        $this->assertSame('2 faktur, 1 lewat jatuh tempo', $kpis['Piutang belum lunas']['hint']);
        $this->assertSame(['bad', 3], [$kpis['Piutang belum lunas']['tone'], $kpis['Piutang belum lunas']['priority']]);

        $tasks = collect($dash['tasks'])->keyBy('label');
        foreach (['Pesanan siap dikirim' => 2, 'Faktur lewat jatuh tempo' => 1] as $label => $count) {
            $this->assertSame($count, $tasks[$label]['count']);
            $this->assertArrayHasKey('url', $tasks[$label]);
        }
        $this->assertSame('bad', $tasks['Faktur lewat jatuh tempo']['tone']);

        $funnel = $this->chart($dash, 'pipeline-tahap');
        $this->assertSame(['funnel', 'tahap', true], [$funnel['type'], $funnel['x'], $funnel['money']]);
        $this->assertSame('nilai', $funnel['series'][0]['name']);
        $this->assertSame(['Prospek baru', 'Dikualifikasi', 'Penawaran', 'Negosiasi', 'Menang'], array_column($funnel['data'], 'tahap'));
        $this->assertSame([0.0, 0.0, 5_000_000.0, 3_000_000.0, 2_000_000.0], array_column($funnel['data'], 'nilai'));

        $monthly = $this->chart($dash, 'faktur-bulanan');
        $this->assertSame(['bar', 'bulan'], [$monthly['type'], $monthly['x']]);
        $this->assertSame(['faktur', 'dibayar'], array_column($monthly['series'], 'name'));
        $this->assertCount(6, $monthly['data']);
        $this->assertSame(today()->month, array_search(end($monthly['data'])['bulan'], ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'], true) + 1);
        $this->assertSame([3_250_000.0, 500_000.0], [array_sum(array_column($monthly['data'], 'faktur')), array_sum(array_column($monthly['data'], 'dibayar'))]);

        $aging = $this->chart($dash, 'umur-piutang');
        $this->assertSame(['stacked', 'kelompok'], [$aging['type'], $aging['x']]);
        $this->assertCount(5, $aging['data']);
        $this->assertSame('Belum jatuh tempo', $aging['data'][0]['kelompok']);
        $this->assertSame([2_000_000.0, 750_000.0, 0.0, 0.0, 0.0], array_column($aging['data'], 'piutang'));

        $tables = collect($dash['tables'])->keyBy('title');
        $overdue = $tables['Faktur lewat jatuh tempo terbesar'];
        $this->assertSame(['number', 'customer', 'due_date', 'outstanding'], array_column($overdue['columns'], 'key'));
        $this->assertCount(1, $overdue['rows']);
        $this->assertSame(750_000.0, $overdue['rows'][0]['outstanding']);
        $this->assertArrayHasKey('url', $overdue['rows'][0]);
        $this->assertSame(['number', 'customer', 'status', 'total'], array_column($tables['Penawaran terbaru']['columns'], 'key'));
        $this->assertCount(2, $tables['Penawaran terbaru']['rows']);
        $this->assertSame('Draf', $tables['Penawaran terbaru']['rows'][0]['status']);
    }

    public function test_sales_sees_only_own_rows_and_no_receivables(): void
    {
        [$a, $b] = $this->sales();
        $provider = new SalesServiceProvider($this->app);

        foreach ([[$a, 5_000_000], [$b, 3_000_000]] as [$user, $amount]) {
            $dash = $this->dash($provider, $user);
            $this->assertSame(Money::rp($amount), collect($dash['kpis'])->firstWhere('label', 'Pipeline berjalan')['value']);
            $this->assertNull(collect($dash['kpis'])->firstWhere('label', 'Piutang belum lunas'));
            $this->assertSame(['pipeline-tahap'], array_column($dash['charts'], 'key'));
            $this->assertSame(['Penawaran terbaru'], array_column($dash['tables'], 'title'));
            $this->assertCount(1, $dash['tables'][0]['rows']);
        }
        $funnel = $this->chart($this->dash($provider, $a), 'pipeline-tahap');
        $this->assertSame([0.0, 0.0, 5_000_000.0, 0.0, 2_000_000.0], array_column($funnel['data'], 'nilai'));
    }

    public function test_users_without_permissions_get_nothing(): void
    {
        $this->sales();
        $nobody = $this->user('');

        $this->assertSame([], (new SalesServiceProvider($this->app))->dashboard($nobody));
        $this->assertSame([], (new InventoryServiceProvider($this->app))->dashboard($nobody));
        $this->assertSame([], (new InventoryServiceProvider($this->app))->dashboard($this->user(Access::SALES)));
    }

    public function test_inventory_tasks_and_stock_value(): void
    {
        $wh = Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
        $low = Item::create(['sku' => 'A', 'name' => 'Sensor', 'sell_price' => 1, 'avg_cost' => 1000, 'min_stock' => 5]);
        Stock::move($low, $wh->id, 1, 'receipt');
        $batchItem = Item::create(['sku' => 'B', 'name' => 'Reagen', 'sell_price' => 1, 'avg_cost' => 2000, 'tracking' => 'batch']);
        $batch = StockBatch::create(['item_id' => $batchItem->id, 'batch_no' => 'B-1', 'expiry_date' => today()->addDays(30)]);
        Stock::move($batchItem, $wh->id, 10, 'receipt', batchId: $batch->id);
        Item::create(['sku' => 'C', 'name' => 'Monitor', 'sell_price' => 1, 'registration_expires' => today()->addDays(10)]);
        $provider = new InventoryServiceProvider($this->app);

        $dash = $this->dash($provider, $this->user(Access::DIREKTUR));
        $tasks = collect($dash['tasks'])->keyBy('label');
        $this->assertCount(3, $tasks);
        foreach ($tasks as $task) {
            $this->assertSame(1, $task['count']);
            $this->assertNotEmpty($task['url']);
            $this->assertContains($task['tone'], ['warn', 'bad', 'info']);
        }
        $this->assertSame('Sensor', $tasks['Stok di bawah minimum']['detail']);
        $this->assertSame('Reagen (B-1)', $tasks['Batch kedaluwarsa ≤ 90 hari']['detail']);
        $this->assertSame(['Nilai persediaan', Money::rp(21_000), 20], [$dash['kpis'][0]['label'], $dash['kpis'][0]['value'], $dash['kpis'][0]['priority']]);

        // Gudang tidak punya izin harga beli: tugas ya, nilai persediaan tidak.
        $warehouse = $this->dash($provider, $this->user(Access::GUDANG));
        $this->assertCount(3, $warehouse['tasks']);
        $this->assertSame([], $warehouse['kpis']);
    }
}
