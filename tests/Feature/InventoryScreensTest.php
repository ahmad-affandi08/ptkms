<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\Inventory\InventoryServiceProvider;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Inventory\Support\Stock;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\PurchasingServiceProvider;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar domain Stok: barang, gudang, penerimaan barang, penyesuaian stok, dan pergerakan stok. */
class InventoryScreensTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite(); // berkas build bersama belum memuat halaman baru
        $this->app->register(InventoryServiceProvider::class);
        $this->app->register(PurchasingServiceProvider::class); // "Terima barang" dari pesanan pembelian bermuara di sini
        // Rute didaftarkan setelah aplikasi menyala (di produksi lewat bootstrap/providers.php), jadi daftar nama perlu disegarkan.
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Registry::flush();
        parent::tearDown();
    }

    private function as(string $role, string ...$permissions): User
    {
        $user = User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
        $this->actingAs($user);

        return $user;
    }

    private function warehouse(): Warehouse
    {
        return Warehouse::first() ?? Warehouse::create(['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true]);
    }

    private function item(array $attributes = []): Item
    {
        return Item::create($attributes + ['sku' => 'ITM-'.(Item::count() + 1), 'name' => 'Barang '.(Item::count() + 1), 'sell_price' => 1000]);
    }

    public function test_each_role_reaches_only_its_stock_screens(): void
    {
        $paths = ['items' => 'items', 'receipts' => 'stock-receipts', 'adjustments' => 'stock-adjustments', 'movements' => 'stock-movements', 'warehouses' => 'warehouses'];
        $expect = [
            Access::GUDANG => ['items' => 200, 'receipts' => 200, 'adjustments' => 200, 'movements' => 200, 'warehouses' => 200],
            Access::SALES => ['items' => 200, 'receipts' => 403, 'adjustments' => 403, 'movements' => 403, 'warehouses' => 403],
            Access::ADMIN_OPERASIONAL => ['items' => 200, 'receipts' => 200, 'adjustments' => 403, 'movements' => 200, 'warehouses' => 403],
            Access::KEUANGAN => ['items' => 403, 'receipts' => 403, 'adjustments' => 403, 'movements' => 403, 'warehouses' => 403],
            Access::TEKNISI => ['items' => 403, 'receipts' => 403, 'adjustments' => 403, 'movements' => 403, 'warehouses' => 403],
            Access::DIREKTUR => ['items' => 200, 'receipts' => 200, 'adjustments' => 200, 'movements' => 200, 'warehouses' => 200],
        ];

        foreach ($expect as $role => $statuses) {
            $this->as($role);
            foreach ($paths as $key => $path) {
                $this->get("/admin/inventory-check/$path")->assertNotFound(); // jalur lama tanpa awalan domain tidak ada
                $this->get(route("admin.inventory.$path.index"))->assertStatus($statuses[$key], "$role -> $path");
            }
        }

        auth()->logout();
        $this->get(route('admin.inventory.items.index'))->assertRedirect(route('admin.login'));
    }

    public function test_the_navigation_lists_stock_entries_by_permission(): void
    {
        // Grup ini juga memuat menu domain lain (mis. Surat Jalan); hanya menu stok yang diperiksa.
        $own = ['Barang & Stok', 'Penerimaan Barang', 'Penyesuaian Stok (Opname)', 'Pergerakan Stok', 'Gudang'];
        $nav = fn (User $u) => collect(Registry::nav($u, Request::create('/admin')))
            ->mapWithKeys(fn ($g) => [$g['group'] => collect($g['items'])->pluck('label')->filter(fn ($l) => in_array($l, $own, true))->values()->all()])->filter()->all();

        $this->assertSame(['Barang & Stok', 'Penerimaan Barang', 'Penyesuaian Stok (Opname)', 'Pergerakan Stok', 'Gudang'], $nav(User::factory()->withRole(Access::GUDANG)->create())['Stok & Pengiriman']);
        $this->assertSame(['Barang & Stok'], $nav(User::factory()->withRole(Access::SALES)->create())['Stok & Pengiriman']);
        $this->assertArrayNotHasKey('Stok & Pengiriman', $nav(User::factory()->withRole(Access::TEKNISI)->create()));
    }

    public function test_items_are_created_validated_and_edited_by_stock_managers(): void
    {
        $this->as(Access::GUDANG);
        $payload = ['sku' => 'USG-1', 'name' => 'USG 4D', 'kind' => 'equipment', 'unit' => 'unit', 'tracking' => 'serial', 'sell_price' => 150000000, 'min_stock' => 1, 'warranty_months' => 12, 'tax_exempt' => true, 'is_active' => true];

        $this->get(route('admin.inventory.items.create'))->assertInertia(fn (Assert $p) => $p->component('admin/inventory/items/form')->where('can_edit', true));
        $this->post(route('admin.inventory.items.store'), $payload)->assertSessionHasNoErrors();
        $item = Item::firstWhere('sku', 'USG-1');
        $this->assertSame('serial', $item->tracking);
        $this->assertSame(150000000.0, $item->sell_price);

        $this->post(route('admin.inventory.items.store'), ['name' => 'Dobel'] + $payload)->assertSessionHasErrors('sku');
        $this->post(route('admin.inventory.items.store'), ['sku' => 'X', 'name' => '', 'kind' => 'nonsense', 'unit' => 'unit', 'tracking' => 'none', 'sell_price' => -5, 'min_stock' => 0, 'warranty_months' => 0])->assertSessionHasErrors(['name', 'kind', 'sell_price']);

        $this->put(route('admin.inventory.items.update', $item), ['name' => 'USG 4D Premium', 'sell_price' => 160000000] + $payload)->assertRedirect(route('admin.inventory.items.edit', $item));
        $this->assertSame('USG 4D Premium', $item->fresh()->name);
    }

    public function test_tracking_cannot_change_once_stock_has_moved_and_cost_is_hidden_without_the_right(): void
    {
        $item = $this->item(['tracking' => 'none', 'avg_cost' => 700]);
        $this->as(Access::GUDANG);
        $this->get(route('admin.inventory.items.edit', $item))->assertInertia(fn (Assert $p) => $p->where('item.avg_cost', null)->where('tracking_locked', false));

        Stock::move($item, $this->warehouse()->id, 5, 'receipt');
        $payload = ['sku' => $item->sku, 'name' => $item->name, 'kind' => 'equipment', 'unit' => 'unit', 'tracking' => 'serial', 'sell_price' => 1000, 'min_stock' => 0, 'warranty_months' => 0];
        $this->put(route('admin.inventory.items.update', $item), $payload)->assertSessionHasNoErrors();
        $this->assertSame('none', $item->fresh()->tracking, 'pelacakan terkunci setelah ada pergerakan');

        $this->as(Access::KEUANGAN, 'stok.lihat');
        $this->get(route('admin.inventory.items.edit', $item))->assertInertia(fn (Assert $p) => $p->where('item.avg_cost', 700)->where('tracking_locked', true));
    }

    public function test_viewers_see_items_read_only_and_cannot_change_them(): void
    {
        $item = $this->item();
        $this->as(Access::SALES);

        $this->get(route('admin.inventory.items.edit', $item))->assertOk()->assertInertia(fn (Assert $p) => $p->where('can_edit', false));
        $this->get(route('admin.inventory.items.create'))->assertForbidden();
        $this->put(route('admin.inventory.items.update', $item), ['name' => 'Diubah'])->assertForbidden();
        $this->post(route('admin.inventory.items.store'), ['sku' => 'N', 'name' => 'N'])->assertForbidden();
        $this->assertNotSame('Diubah', $item->fresh()->name);
    }

    public function test_the_item_list_shows_active_items_first_and_filters_low_stock(): void
    {
        $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $low = $this->item(['name' => 'Gel USG', 'min_stock' => 5]);
        $ok = $this->item(['name' => 'Probe', 'min_stock' => 2]);
        $off = $this->item(['name' => 'Kabel lama', 'is_active' => false]);
        $service = $this->item(['name' => 'Jasa kalibrasi', 'kind' => 'service', 'min_stock' => 9]);
        Stock::move($low, $wh->id, 1, 'receipt');
        Stock::move($ok, $wh->id, 4, 'receipt');

        $names = fn ($url) => collect($this->get($url)->viewData('page')['props']['table']['data'])->pluck('name')->all();
        $this->assertEqualsCanonicalizing(['Gel USG', 'Probe', 'Jasa kalibrasi'], $names(route('admin.inventory.items.index')), 'awalnya hanya yang aktif');
        $this->assertEqualsCanonicalizing(['Gel USG', 'Probe', 'Jasa kalibrasi', 'Kabel lama'], $names(route('admin.inventory.items.index', ['filters' => ['active' => 'all']])));
        $this->assertSame(['Gel USG'], $names(route('admin.inventory.items.index', ['filters' => ['low' => '1']])), 'jasa tidak punya stok; barang cukup tidak tampil');
        $this->assertNotEmpty($service);
        $this->assertNotEmpty($off);

        $row = collect($this->get(route('admin.inventory.items.index'))->viewData('page')['props']['table']['data'])->firstWhere('name', 'Gel USG');
        $this->assertTrue($row['low']);
        $this->assertSame(1.0, (float) $row['stock']);
    }

    public function test_warehouses_are_managed_and_only_one_is_the_default(): void
    {
        $this->as(Access::GUDANG);
        $this->post(route('admin.inventory.warehouses.store'), ['code' => 'GD1', 'name' => 'Gudang Utama', 'is_default' => true])->assertRedirect(route('admin.inventory.warehouses.index'));
        $this->post(route('admin.inventory.warehouses.store'), ['code' => 'GD1', 'name' => 'Lain'])->assertSessionHasErrors('code');
        $this->post(route('admin.inventory.warehouses.store'), ['code' => 'GD2', 'name' => 'Cabang', 'is_default' => true])->assertSessionHasNoErrors();

        $this->assertSame('GD2', Warehouse::default()->code);
        $this->assertSame(1, Warehouse::where('is_default', true)->count());

        $first = Warehouse::firstWhere('code', 'GD1');
        $this->put(route('admin.inventory.warehouses.update', $first), ['code' => 'GD1', 'name' => 'Gudang Pusat'])->assertSessionHasNoErrors();
        $this->assertSame('Gudang Pusat', $first->fresh()->name);
        $this->get(route('admin.inventory.warehouses.index'))->assertInertia(fn (Assert $p) => $p->component('admin/inventory/warehouses/index')->has('table.data', 2));
    }

    private function receiptPayload(Warehouse $wh, array $lines, array $extra = []): array
    {
        return ['warehouse_id' => $wh->id, 'received_on' => today()->toDateString(), 'lines' => $lines] + $extra;
    }

    public function test_receiving_goods_with_serial_numbers_then_posting_adds_stock(): void
    {
        $keeper = $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $usg = $this->item(['sku' => 'USG-1', 'name' => 'USG 4D', 'tracking' => 'serial']);

        $this->post(route('admin.inventory.stock-receipts.store'), $this->receiptPayload($wh, [['item_id' => $usg->id, 'qty' => 2, 'unit_cost' => 700000, 'serials' => ['SN-A', 'SN-B']]]))->assertSessionHasNoErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->assertStringContainsString('/GR/KMS/', $receipt->number);
        $this->assertSame($keeper->id, $receipt->created_by);
        $this->assertSame(['SN-A', 'SN-B'], $receipt->lines()->first()->serials);
        $this->assertSame(0.0, $usg->onHand(), 'draf belum menambah stok');

        $this->get(route('admin.inventory.stock-receipts.edit', $receipt))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/inventory/stock-receipts/form')->where('receipt.lines.0.serials', ['SN-A', 'SN-B']));
        $this->get(route('admin.inventory.stock-receipts.index'))->assertInertia(fn (Assert $p) => $p->where('table.data.0.post_url', route('admin.inventory.stock-receipts.post', $receipt)));

        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertRedirect(route('admin.inventory.stock-receipts.show', $receipt))->assertSessionHas('success');
        $this->assertSame(2.0, $usg->onHand());
        $this->assertSame(2, StockSerial::where('item_id', $usg->id)->where('status', 'in_stock')->count());
        $this->assertSame('posted', $receipt->fresh()->status);

        // Setelah diposting dokumen terkunci: edit membuka tampilan baca, perubahan dan hapus ditolak sebagai galat bisnis.
        $this->get(route('admin.inventory.stock-receipts.edit', $receipt))->assertRedirect(route('admin.inventory.stock-receipts.show', $receipt));
        $this->get(route('admin.inventory.stock-receipts.show', $receipt))->assertInertia(fn (Assert $p) => $p->component('admin/inventory/stock-receipts/show')->where('receipt.lines.0.item', 'USG 4D'));
        $this->put(route('admin.inventory.stock-receipts.update', $receipt), $this->receiptPayload($wh, [['item_id' => $usg->id, 'qty' => 1, 'serials' => ['SN-Z']]]))->assertSessionHas('error');
        $this->delete(route('admin.inventory.stock-receipts.destroy', $receipt))->assertSessionHas('error');
        $this->assertSame(1, StockReceipt::count());
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertSessionHas('error');
        $this->assertSame(2.0, $usg->onHand(), 'tidak diposting dua kali');
    }

    public function test_a_receipt_line_needs_what_the_item_tracking_requires(): void
    {
        $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $serial = $this->item(['tracking' => 'serial']);
        $batch = $this->item(['tracking' => 'batch']);
        $plain = $this->item();
        $service = $this->item(['kind' => 'service']);
        $url = route('admin.inventory.stock-receipts.store');

        $this->post($url, $this->receiptPayload($wh, [['item_id' => $serial->id, 'qty' => 1]]))->assertSessionHasErrors('lines.0.serials');
        $this->post($url, $this->receiptPayload($wh, [['item_id' => $batch->id, 'qty' => 1]]))->assertSessionHasErrors(['lines.0.batch_no', 'lines.0.expiry_date']);
        $this->post($url, $this->receiptPayload($wh, [['item_id' => $service->id, 'qty' => 1]]))->assertSessionHasErrors('lines.0.item_id');
        $this->post($url, $this->receiptPayload($wh, [['item_id' => $plain->id, 'qty' => 0]]))->assertSessionHasErrors('lines.0.qty');
        $this->post($url, $this->receiptPayload($wh, []))->assertSessionHasErrors('lines');
        $this->assertSame(0, StockReceipt::count());

        // Batch dan kedaluwarsa tersimpan; isian batch pada barang tanpa pelacakan dibuang.
        $this->post($url, $this->receiptPayload($wh, [
            ['item_id' => $batch->id, 'qty' => 10, 'unit_cost' => 5000, 'batch_no' => 'B-1', 'expiry_date' => today()->addYear()->toDateString()],
            ['item_id' => $plain->id, 'qty' => 3, 'batch_no' => 'IGNORED', 'serials' => ['X']],
        ]))->assertSessionHasNoErrors();
        $receipt = StockReceipt::firstOrFail();
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertSessionHas('success');
        $this->assertSame(10.0, $batch->onHand(null, StockBatch::firstWhere('batch_no', 'B-1')->id));
        $this->assertNull($receipt->lines()->where('item_id', $plain->id)->first()->batch_no);
        $this->assertSame(3.0, $plain->onHand());
    }

    public function test_a_draft_can_be_changed_and_deleted_and_a_failing_post_is_reported_as_an_error(): void
    {
        $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $serial = $this->item(['tracking' => 'serial']);
        $plain = $this->item();

        $this->post(route('admin.inventory.stock-receipts.store'), $this->receiptPayload($wh, [['item_id' => $plain->id, 'qty' => 1]]));
        $receipt = StockReceipt::firstOrFail();
        $this->put(route('admin.inventory.stock-receipts.update', $receipt), $this->receiptPayload($wh, [['item_id' => $plain->id, 'qty' => 6, 'unit_cost' => 100], ['item_id' => $serial->id, 'qty' => 2, 'serials' => ['S1']]], ['supplier_name' => 'PT Medika']))->assertSessionHasNoErrors();
        $this->assertSame(2, $receipt->lines()->count());
        $this->assertSame('PT Medika', $receipt->fresh()->supplier_name);

        // Dua unit tetapi satu nomor seri: aturan model menolak saat posting, dan tidak ada stok yang masuk.
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertSessionHas('error');
        $this->assertSame('draft', $receipt->fresh()->status);
        $this->assertSame(0.0, $plain->onHand());

        $this->delete(route('admin.inventory.stock-receipts.destroy', $receipt))->assertRedirect(route('admin.inventory.stock-receipts.index'));
        $this->assertSame(0, StockReceipt::count());
    }

    public function test_read_only_stock_viewers_can_open_receipts_but_not_create_or_post_them(): void
    {
        $keeper = User::factory()->withRole(Access::GUDANG)->create();
        $wh = $this->warehouse();
        $plain = $this->item();
        $receipt = StockReceipt::create(['number' => 'GR-1', 'warehouse_id' => $wh->id, 'received_on' => today(), 'created_by' => $keeper->id]);
        $receipt->lines()->create(['item_id' => $plain->id, 'qty' => 1]);

        $this->as(Access::ADMIN_OPERASIONAL);
        $this->get(route('admin.inventory.stock-receipts.index'))->assertInertia(fn (Assert $p) => $p->where('urls.create', null)->where('table.data.0.post_url', null));
        $this->get(route('admin.inventory.stock-receipts.show', $receipt))->assertOk();
        $this->get(route('admin.inventory.stock-receipts.create'))->assertForbidden();
        $this->get(route('admin.inventory.stock-receipts.edit', $receipt))->assertForbidden();
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertForbidden();
        $this->delete(route('admin.inventory.stock-receipts.destroy', $receipt))->assertForbidden();
        $this->assertSame('draft', $receipt->fresh()->status);
    }

    public function test_a_receipt_from_an_order_shows_its_order_and_cannot_point_at_foreign_order_lines(): void
    {
        $keeper = $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $plain = $this->item();
        $supplier = Supplier::create(['name' => 'PT Medika Prima']);
        $order = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $wh->id, 'created_by' => $keeper->id]);
        $line = $order->lines()->create(['item_id' => $plain->id, 'description' => 'Tip', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000, 'tax_rate' => 0]);
        $other = PurchaseOrder::create(['supplier_id' => $supplier->id, 'warehouse_id' => $wh->id, 'created_by' => $keeper->id]);
        $foreign = $other->lines()->create(['item_id' => $plain->id, 'description' => 'Tip', 'qty' => 5, 'unit' => 'unit', 'unit_price' => 1000, 'tax_rate' => 0]);
        $order->refresh()->update(['status' => 'approved']);

        $receipt = $order->receive();
        $this->get(route('admin.inventory.stock-receipts.edit', $receipt))->assertInertia(fn (Assert $p) => $p->where('receipt.purchase_order', $order->number)->where('receipt.lines.0.purchase_order_line_id', $line->id)->where('receipt.lines.0.qty', 10));
        $this->get(route('admin.inventory.stock-receipts.index'))->assertInertia(fn (Assert $p) => $p->where('table.data.0.reference', $order->number));

        $this->put(route('admin.inventory.stock-receipts.update', $receipt), $this->receiptPayload($wh, [['item_id' => $plain->id, 'qty' => 5, 'purchase_order_line_id' => $foreign->id]]))->assertSessionHasErrors('lines.0.purchase_order_line_id');
        $this->put(route('admin.inventory.stock-receipts.update', $receipt), $this->receiptPayload($wh, [['item_id' => $plain->id, 'qty' => 4, 'unit_cost' => 1000, 'purchase_order_line_id' => $line->id]]))->assertSessionHasNoErrors();
        $this->post(route('admin.inventory.stock-receipts.post', $receipt))->assertSessionHas('success');
        $this->assertSame('partial', $order->fresh()->status);
        $this->assertSame(4.0, $line->fresh()->qty_received);
        $this->get(route('admin.inventory.stock-receipts.show', $receipt))->assertInertia(fn (Assert $p) => $p->where('receipt.purchase_order', $order->number));
    }

    public function test_stock_adjustments_post_the_difference_and_refuse_to_go_below_zero(): void
    {
        $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $plain = $this->item();
        $batchItem = $this->item(['tracking' => 'batch']);
        $serial = $this->item(['tracking' => 'serial']);
        $batch = StockBatch::create(['item_id' => $batchItem->id, 'batch_no' => 'B-9', 'expiry_date' => today()->addMonths(6)]);
        Stock::move($plain, $wh->id, 5, 'receipt');
        $url = route('admin.inventory.stock-adjustments.store');
        $payload = fn (array $lines, string $reason = 'Opname akhir tahun') => ['warehouse_id' => $wh->id, 'adjusted_on' => today()->toDateString(), 'reason' => $reason, 'lines' => $lines];

        $this->post($url, $payload([['item_id' => $serial->id, 'qty_diff' => 1]]))->assertSessionHasErrors('lines.0.item_id');
        $this->post($url, $payload([['item_id' => $batchItem->id, 'qty_diff' => 1]]))->assertSessionHasErrors('lines.0.batch_id');
        $this->post($url, $payload([['item_id' => $plain->id, 'qty_diff' => '']]))->assertSessionHasErrors('lines.0.qty_diff');
        $this->post($url, $payload([['item_id' => $plain->id, 'qty_diff' => 1]], ''))->assertSessionHasErrors('reason');
        $this->assertSame(0, StockAdjustment::count());

        $this->post($url, $payload([['item_id' => $plain->id, 'qty_diff' => -3], ['item_id' => $batchItem->id, 'batch_id' => $batch->id, 'qty_diff' => 2]]))->assertSessionHasNoErrors();
        $adjustment = StockAdjustment::firstOrFail();
        $this->assertStringContainsString('/ADJ/KMS/', $adjustment->number);
        $this->post(route('admin.inventory.stock-adjustments.post', $adjustment))->assertRedirect(route('admin.inventory.stock-adjustments.show', $adjustment))->assertSessionHas('success');
        $this->assertSame(2.0, $plain->onHand());
        $this->assertSame(2.0, $batchItem->onHand(null, $batch->id));
        $this->get(route('admin.inventory.stock-adjustments.show', $adjustment))->assertInertia(fn (Assert $p) => $p->component('admin/inventory/stock-adjustments/show')->where('adjustment.status', 'posted'));
        $this->get(route('admin.inventory.stock-adjustments.edit', $adjustment))->assertRedirect(route('admin.inventory.stock-adjustments.show', $adjustment));
        $this->put(route('admin.inventory.stock-adjustments.update', $adjustment), $payload([['item_id' => $plain->id, 'qty_diff' => 1]]))->assertSessionHas('error');

        // Mengurangi lebih dari yang ada: ditolak saat posting, stok tidak berubah.
        $this->post($url, $payload([['item_id' => $plain->id, 'qty_diff' => -50]]));
        $big = StockAdjustment::latest('id')->first();
        $this->post(route('admin.inventory.stock-adjustments.post', $big))->assertSessionHas('error');
        $this->assertSame('draft', $big->fresh()->status);
        $this->assertSame(2.0, $plain->onHand());
        $this->delete(route('admin.inventory.stock-adjustments.destroy', $big))->assertRedirect(route('admin.inventory.stock-adjustments.index'));
        $this->assertSame(1, StockAdjustment::count());
    }

    public function test_adjustments_are_closed_to_read_only_roles(): void
    {
        $this->as(Access::ADMIN_OPERASIONAL);
        $this->get(route('admin.inventory.stock-adjustments.index'))->assertForbidden();
        $this->post(route('admin.inventory.stock-adjustments.store'), [])->assertForbidden();
        $this->get(route('admin.inventory.warehouses.create'))->assertForbidden();
    }

    public function test_the_movement_ledger_is_read_only_and_filterable(): void
    {
        $keeper = $this->as(Access::GUDANG);
        $wh = $this->warehouse();
        $a = $this->item(['name' => 'Alfa']);
        $b = $this->item(['name' => 'Beta']);
        $receipt = StockReceipt::create(['number' => 'GR-77', 'warehouse_id' => $wh->id, 'received_on' => today()]);
        Stock::move($a, $wh->id, 5, 'receipt', $keeper, $receipt);
        Stock::move($b, $wh->id, -1, 'adjustment', $keeper);

        $this->get(route('admin.inventory.stock-movements.index'))->assertInertia(fn (Assert $p) => $p->component('admin/inventory/stock-movements/index')->has('table.data', 2));
        $this->get(route('admin.inventory.stock-movements.index', ['filters' => ['item_id' => $a->id]]))->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.item', 'Alfa')->where('table.data.0.document', 'GR-77'));
        $this->get(route('admin.inventory.stock-movements.index', ['filters' => ['type' => 'adjustment']]))->assertInertia(fn (Assert $p) => $p->has('table.data', 1)->where('table.data.0.item', 'Beta'));
        $this->get(route('admin.inventory.stock-movements.index', ['search' => 'Alfa']))->assertInertia(fn (Assert $p) => $p->has('table.data', 1));

        // Tidak ada rute tulis: ubah dan hapus pun ditolak di tingkat rute.
        $this->post(route('admin.inventory.stock-movements.index'))->assertStatus(405);
        $this->assertSame(2, StockMovement::count());
    }

    public function test_the_dashboard_shows_the_stock_alerts_for_stock_viewers(): void
    {
        $this->item(['name' => 'Gel USG', 'min_stock' => 5]);
        $this->item(['name' => 'Ventilator', 'registration_expires' => today()->addDays(30)]);
        $batchItem = $this->item(['name' => 'Reagen', 'tracking' => 'batch']);
        $batch = StockBatch::create(['item_id' => $batchItem->id, 'batch_no' => 'R-1', 'expiry_date' => today()->addDays(10)]);
        Stock::move($batchItem, $this->warehouse()->id, 3, 'receipt', null, null, null, $batch->id);

        $this->as(Access::GUDANG);
        $this->get(route('admin.dashboard'))->assertOk()->assertInertia(function (Assert $page) {
            $cards = collect($page->toArray()['props']['sections'])->firstWhere('title', 'Stok')['cards'];
            $this->assertSame(['Stok di bawah minimum', 'Batch kedaluwarsa ≤ 90 hari', 'Izin edar berakhir ≤ 90 hari'], array_column($cards, 'label'));
            $this->assertSame([1, 1, 1], array_column($cards, 'value'));
            $this->assertStringContainsString('Gel USG', $cards[0]['description']);
            $this->assertStringContainsString('Reagen (R-1)', $cards[1]['description']);
            $this->assertStringContainsString('Ventilator', $cards[2]['description']);
        });

        $this->as(Access::SALES);
        $this->get(route('admin.dashboard'))->assertInertia(fn (Assert $p) => $this->assertNull(collect($p->toArray()['props']['sections'])->firstWhere('title', 'Stok')));
    }
}
