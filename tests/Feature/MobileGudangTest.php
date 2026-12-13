<?php

namespace Tests\Feature;

use App\Domain\Accounting\Support\Chart;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockSerial;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Mobile\Http\Controllers\GudangFeed;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\SalesOrder;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Gudang di aplikasi mobile (/m/gudang): beranda, cek stok, penerimaan barang, dan pengiriman. */
class MobileGudangTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        Chart::ensure();
        // Beranda (area lain) mendaftarkan rute ini; props bersama admin membutuhkannya, jadi sediakan pengganti bila belum ada.
        if (! Route::has('admin.mobile.home')) {
            Route::get('/admin/m-stub-home', fn () => 'ok')->name('admin.mobile.home');
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    private function user(string $role, string ...$permissions): User
    {
        return User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);
    }

    private function warehouse(string $name = 'Gudang Utama', string $code = 'GU'): Warehouse
    {
        return Warehouse::firstWhere('code', $code) ?? Warehouse::create(['code' => $code, 'name' => $name, 'is_default' => Warehouse::count() === 0]);
    }

    /** @param array<string, mixed> $attributes */
    private function item(array $attributes = []): Item
    {
        $n = Item::count() + 1;

        return Item::create($attributes + ['sku' => "ITM-$n", 'name' => "Barang $n", 'sell_price' => 1000, 'unit' => 'unit']);
    }

    private function draft(Item $item, float $qty = 2, ?string $serial = null): StockReceipt
    {
        $receipt = StockReceipt::create(['number' => 'GR-T'.(StockReceipt::count() + 1), 'warehouse_id' => $this->warehouse()->id, 'received_on' => today(), 'supplier_name' => 'PT Medika']);
        $receipt->lines()->create(['item_id' => $item->id, 'qty' => $qty, 'unit_cost' => 700000, 'serials' => $serial ? [$serial] : null]);

        return $receipt;
    }

    private function stock(Item $item, float $qty, ?Warehouse $wh = null): void
    {
        StockMovement::create(['item_id' => $item->id, 'warehouse_id' => ($wh ?? $this->warehouse())->id, 'qty' => $qty, 'type' => 'adjustment', 'moved_at' => now()]);
    }

    /** @param list<string> $serials */
    private function delivery(Item $item, float $qty = 1, array $serials = []): DeliveryOrder
    {
        $customer = Customer::create(['name' => 'RS Harapan', 'status' => 'active', 'address' => 'Jl. Melati 5', 'city' => 'Bandung']);
        $order = SalesOrder::create(['customer_id' => $customer->id, 'order_date' => today(), 'status' => 'confirmed']);
        $line = $order->lines()->create(['item_id' => $item->id, 'description' => $item->name, 'qty' => $qty, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $delivery = DeliveryOrder::create(['sales_order_id' => $order->id, 'warehouse_id' => $this->warehouse()->id, 'delivery_date' => today()]);
        $delivery->lines()->create(['sales_order_line_id' => $line->id, 'qty' => $qty, 'serials' => $serials ?: null]);

        return $delivery;
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  list<array<string, mixed>>|null  $lines
     * @return array<string, mixed>
     */
    private function payload(StockReceipt $receipt, array $extra = [], ?array $lines = null): array
    {
        return [
            'supplier_doc_no' => 'SJ-77', 'notes' => 'Kardus penyok',
            'lines' => $lines ?? $receipt->lines->map(fn ($l) => ['id' => $l->id, 'qty' => $l->qty, 'batch_no' => $l->batch_no, 'expiry_date' => $l->expiry_date?->toDateString(), 'serials' => $l->serials])->all(),
            ...$extra,
        ];
    }

    // --- Akses ----------------------------------------------------------------------------------------------------

    public function test_each_role_reaches_only_its_warehouse_screens(): void
    {
        $item = $this->item();
        $receipt = $this->draft($item);
        $delivery = $this->delivery($item);
        $paths = [
            'home' => route('admin.mobile.gudang.index'), 'stok' => route('admin.mobile.gudang.stok.index'), 'item' => route('admin.mobile.gudang.stok.show', $item->id),
            'terima' => route('admin.mobile.gudang.terima.index'), 'receipt' => route('admin.mobile.gudang.terima.show', $receipt->id),
            'kirim' => route('admin.mobile.gudang.kirim.index'), 'delivery' => route('admin.mobile.gudang.kirim.show', $delivery->id),
        ];
        $expect = [
            Access::GUDANG => array_fill_keys(array_keys($paths), 200),
            Access::DIREKTUR => array_fill_keys(array_keys($paths), 200),
            Access::ADMIN_OPERASIONAL => array_fill_keys(array_keys($paths), 200),
            Access::SALES => array_fill_keys(array_keys($paths), 403),
            Access::TEKNISI => array_fill_keys(array_keys($paths), 403),
            Access::KEUANGAN => array_fill_keys(array_keys($paths), 403),
        ];

        foreach ($expect as $role => $statuses) {
            $this->actingAs($this->user($role));
            foreach ($paths as $key => $url) {
                $this->assertSame($statuses[$key], $this->get($url)->getStatusCode(), "$role -> $key");
            }
        }

        // Pemegang pengiriman.kelola saja: beranda dan pengiriman, tanpa barang dan penerimaan (seperti desktop).
        $this->actingAs($this->user('', 'pengiriman.kelola'));
        $this->get($paths['home'])->assertOk();
        $this->get($paths['kirim'])->assertOk();
        $this->get($paths['stok'])->assertForbidden();
        $this->get($paths['terima'])->assertForbidden();

        auth()->logout();
        $this->get($paths['home'])->assertRedirect();
    }

    public function test_write_actions_need_the_manage_permissions(): void
    {
        $item = $this->item();
        $receipt = $this->draft($item);
        $delivery = $this->delivery($item);
        $this->stock($item, 5);
        $viewer = $this->user('', 'stok.lihat');
        $this->actingAs($viewer);

        $this->put(route('admin.mobile.gudang.terima.update', $receipt->id), $this->payload($receipt->load('lines')))->assertForbidden();
        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), $this->payload($receipt))->assertForbidden();
        $this->post(route('admin.mobile.gudang.kirim.ship', $delivery->id))->assertForbidden();
        $this->get(route('admin.mobile.gudang.terima.show', $receipt->id))->assertInertia(fn (Assert $p) => $p->where('editable', false)->where('urls.save', null));
        $this->get(route('admin.mobile.gudang.kirim.show', $delivery->id))->assertInertia(fn (Assert $p) => $p->where('can_ship', false));

        $this->assertSame('draft', $receipt->fresh()->status);
        $this->assertSame('draft', $delivery->fresh()->status);
    }

    // --- Beranda dan cek stok -------------------------------------------------------------------------------------

    public function test_home_counts_waiting_work_and_low_stock(): void
    {
        $low = $this->item(['min_stock' => 5]);
        $this->stock($low, 2);
        $this->stock($this->item(['min_stock' => 5]), 9);
        $this->draft($low);
        $this->delivery($low);
        $posted = $this->draft($low);
        $posted->update(['status' => 'posted']);

        $this->actingAs($this->user(Access::GUDANG))->get(route('admin.mobile.gudang.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/m/gudang/index')
            ->where('doors.terima.count', 1)->where('doors.kirim.count', 1)->where('doors.stok.low', 1));
    }

    public function test_stock_search_finds_by_name_sku_model_and_serial_with_per_warehouse_totals(): void
    {
        $second = $this->warehouse('Gudang Cabang', 'GC');
        $usg = $this->item(['sku' => 'USG-9', 'name' => 'USG Portabel', 'model' => 'X9', 'tracking' => 'serial', 'min_stock' => 5]);
        $this->stock($usg, 3);
        $this->stock($usg, 1, $second);
        $this->item(['sku' => 'JEL-1', 'name' => 'Gel USG']);
        StockSerial::create(['item_id' => $usg->id, 'serial_no' => 'SN-0042', 'warehouse_id' => $this->warehouse()->id, 'status' => 'in_stock']);
        $this->actingAs($this->user(Access::GUDANG));
        $search = fn (string $q) => $this->get(route('admin.mobile.gudang.stok.index', ['q' => $q]));

        $search('portabel')->assertInertia(fn (Assert $p) => $p->component('admin/m/gudang/stok/index')->where('mode', 'cari')->has('items', 1)
            ->where('items.0.sku', 'USG-9')->where('items.0.total', 4)->where('items.0.low', true)->where('items.0.min_stock', 5)
            ->where('items.0.warehouses', [['name' => 'Gudang Cabang', 'qty' => 1], ['name' => 'Gudang Utama', 'qty' => 3]]));
        $search('x9')->assertInertia(fn (Assert $p) => $p->has('items', 1));
        $search('USG')->assertInertia(fn (Assert $p) => $p->has('items', 2));
        $search('SN-0042')->assertInertia(fn (Assert $p) => $p->has('items', 1)->where('items.0.serial.serial_no', 'SN-0042')->where('items.0.serial.status', 'Di gudang'));
        $search('tidak-ada')->assertInertia(fn (Assert $p) => $p->has('items', 0));
        $search('')->assertInertia(fn (Assert $p) => $p->where('mode', 'minimum')->has('items', 1)->where('items.0.sku', 'USG-9'));
    }

    public function test_item_detail_shows_stock_movements_and_serials_and_hides_cost_without_the_right(): void
    {
        $usg = $this->item(['name' => 'USG Portabel', 'tracking' => 'serial', 'avg_cost' => 700000]);
        $receipt = $this->draft($usg, 1, 'SN-1');
        $receipt->post($keeper = $this->user(Access::GUDANG));
        $url = route('admin.mobile.gudang.stok.show', $usg->id);

        $response = $this->actingAs($keeper)->get($url.'?serial=SN-1');
        $response->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/m/gudang/stok/show')
            ->where('item.total', 1)->where('cost', null)->where('serials.items.0.serial_no', 'SN-1')->where('serials.focus.status_label', 'Di gudang')
            ->where('movements.0.type', 'receipt')->where('movements.0.document', $receipt->number));
        $this->assertStringNotContainsString('700000', (string) $response->getContent());
        $this->assertStringNotContainsString('avg_cost', (string) $response->getContent());

        $manager = $this->user(Access::GUDANG, 'harga-beli.lihat');
        $this->actingAs($manager)->get($url)->assertInertia(fn (Assert $p) => $p->where('cost.avg', fn ($v) => (float) $v === 700000.0)->where('cost.value', fn ($v) => (float) $v === 700000.0));

        // Daftar tidak pernah membawa harga pokok, bahkan bagi pemegang izinnya.
        $list = $this->get(route('admin.mobile.gudang.stok.index', ['q' => 'USG']));
        $list->assertOk();
        $this->assertStringNotContainsString('avg_cost', (string) $list->getContent());
    }

    // --- Penerimaan -----------------------------------------------------------------------------------------------

    public function test_receipts_list_drafts_and_creates_a_draft_from_an_approved_order(): void
    {
        $item = $this->item();
        $this->draft($item);
        $order = PurchaseOrder::create(['supplier_id' => Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30])->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $this->user(Access::GUDANG)->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Barang', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);

        $keeper = $this->user(Access::GUDANG);
        $this->actingAs($keeper)->get(route('admin.mobile.gudang.terima.index'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('admin/m/gudang/terima/index')->has('receipts', 1)->where('orders.0.number', $order->number)->where('orders.0.supplier', 'PT Medika Prima'));

        $response = $this->post(route('admin.mobile.gudang.terima.receive', $order->id));
        $receipt = StockReceipt::where('purchase_order_id', $order->id)->firstOrFail();
        $response->assertRedirect(route('admin.mobile.gudang.terima.show', $receipt->id));
        $this->assertSame(10.0, (float) $receipt->lines()->first()->qty);

        // Sudah ada draf untuk pesanan ini: tidak muncul lagi, dan tidak bisa dibuat dobel.
        $this->get(route('admin.mobile.gudang.terima.index'))->assertInertia(fn (Assert $p) => $p->where('orders', []));
        $this->post(route('admin.mobile.gudang.terima.receive', $order->id))->assertSessionHas('error');
        $this->assertSame(1, StockReceipt::where('purchase_order_id', $order->id)->count());

        $this->actingAs($this->user('', 'stok.kelola'))->post(route('admin.mobile.gudang.terima.receive', $order->id))->assertForbidden();
    }

    public function test_receipt_detail_never_carries_the_purchase_price(): void
    {
        $receipt = $this->draft($this->item(['name' => 'Tip USG']), 3);

        $response = $this->actingAs($this->user(Access::GUDANG))->get(route('admin.mobile.gudang.terima.show', $receipt->id));
        $response->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/m/gudang/terima/show')->where('editable', true)->where('receipt.lines.0.qty', 3)->missing('receipt.lines.0.unit_cost'));
        $this->assertStringNotContainsString('700000', (string) $response->getContent());
        $this->assertStringNotContainsString('unit_cost', (string) $response->getContent());
    }

    public function test_posting_a_receipt_updates_stock_serials_cost_and_journal_and_keeps_the_price(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $usg = $this->item(['name' => 'USG Portabel', 'tracking' => 'serial']);
        $tip = $this->item(['name' => 'Tip', 'avg_cost' => 0]);
        $receipt = StockReceipt::create(['number' => 'GR-M1', 'warehouse_id' => $this->warehouse()->id, 'received_on' => today()]);
        $usgLine = $receipt->lines()->create(['item_id' => $usg->id, 'qty' => 2, 'unit_cost' => 700000]);
        $tipLine = $receipt->lines()->create(['item_id' => $tip->id, 'qty' => 5, 'unit_cost' => 100000]);

        $this->actingAs($keeper)->post(route('admin.mobile.gudang.terima.post', $receipt->id), [
            'supplier_doc_no' => 'SJ-77', 'notes' => 'Lengkap',
            'lines' => [['id' => $usgLine->id, 'qty' => 2, 'serials' => ['SN-A', 'SN-B']], ['id' => $tipLine->id, 'qty' => 4]],
        ])->assertRedirect(route('admin.mobile.gudang.terima.show', $receipt->id))->assertSessionHas('success');

        $this->assertSame('posted', $receipt->fresh()->status);
        $this->assertSame('SJ-77', $receipt->fresh()->supplier_doc_no);
        $this->assertSame(2.0, $usg->onHand());
        $this->assertSame(4.0, $tip->onHand());
        $this->assertSame(['SN-A', 'SN-B'], StockSerial::where('item_id', $usg->id)->orderBy('serial_no')->pluck('serial_no')->all());
        $this->assertSame(100000.0, (float) $tipLine->fresh()->unit_cost, 'harga beli tidak disentuh');
        $this->assertSame(100000.0, $tip->fresh()->avg_cost, 'harga pokok dihitung seperti di desktop');
        $this->assertDatabaseHas('journals', ['source_key' => "receipt:{$receipt->id}"]);

        // Sudah diposting: terkunci.
        $this->put(route('admin.mobile.gudang.terima.update', $receipt->id), ['lines' => [['id' => $tipLine->id, 'qty' => 9]]])->assertSessionHas('error');
        $this->assertSame(4.0, (float) $tipLine->fresh()->qty);
    }

    public function test_posting_rejects_duplicate_or_missing_serials_and_keeps_the_draft(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $usg = $this->item(['tracking' => 'serial']);
        StockSerial::create(['item_id' => $usg->id, 'serial_no' => 'SN-TAKEN', 'warehouse_id' => $this->warehouse()->id, 'status' => 'in_stock']);
        $receipt = $this->draft($usg, 2);
        $line = $receipt->lines()->first();
        $this->actingAs($keeper);

        // Serial sudah terdaftar: ditolak oleh aturan posting yang sama dengan desktop; isian tersimpan sebagai draf.
        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 2, 'serials' => ['SN-NEW', 'SN-TAKEN']]]])->assertSessionHas('error');
        $this->assertSame('draft', $receipt->fresh()->status);
        $this->assertSame(['SN-NEW', 'SN-TAKEN'], $line->fresh()->serials);
        $this->assertSame(0.0, $usg->onHand(), 'tidak ada stok masuk sebagian');
        $this->assertSame(0, StockSerial::where('serial_no', 'SN-NEW')->count());

        // Serial ganda dalam satu baris, dan jumlah serial tidak sama dengan jumlah barang.
        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 2, 'serials' => ['SN-X', 'SN-X']]]])->assertSessionHas('error');
        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 2, 'serials' => ['SN-ONLY']]]])->assertSessionHas('error');
        // Tanpa serial sama sekali: galat validasi pada barisnya.
        $this->put(route('admin.mobile.gudang.terima.update', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 2, 'serials' => []]]])->assertSessionHasErrors('lines.0.serials');
        $this->assertSame('draft', $receipt->fresh()->status);
    }

    public function test_saving_validates_batches_ownership_and_drops_lines_that_did_not_arrive(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $reagent = $this->item(['tracking' => 'batch', 'name' => 'Reagen']);
        $tip = $this->item(['name' => 'Tip']);
        $receipt = $this->draft($reagent, 10);
        $tipLine = $receipt->lines()->create(['item_id' => $tip->id, 'qty' => 5, 'unit_cost' => 1000]);
        $reagentLine = $receipt->lines()->first();
        $other = $this->draft($tip, 1)->lines()->first();
        $url = route('admin.mobile.gudang.terima.update', $receipt->id);
        $this->actingAs($keeper);

        $this->put($url, ['lines' => [['id' => $reagentLine->id, 'qty' => 10]]])->assertSessionHasErrors(['lines.0.batch_no', 'lines.0.expiry_date']);
        $this->put($url, ['lines' => [['id' => $other->id, 'qty' => 1]]])->assertSessionHasErrors('lines.0.id');
        $this->put($url, ['lines' => [['id' => $tipLine->id, 'qty' => 0]]])->assertSessionHasErrors('lines.0.qty');

        // Tip tidak datang: dihapus dari draf; reagen tersimpan dengan batch.
        $this->put($url, ['notes' => 'Tip belum datang', 'lines' => [['id' => $reagentLine->id, 'qty' => 8, 'batch_no' => 'B-1', 'expiry_date' => '2027-12-31']]])->assertSessionHasNoErrors()->assertSessionHas('success');
        $this->assertSame(1, $receipt->lines()->count());
        $this->assertSame(8.0, (float) $reagentLine->fresh()->qty);
        $this->assertSame('B-1', $reagentLine->fresh()->batch_no);
        $this->assertSame(700000.0, (float) $reagentLine->fresh()->unit_cost);
        $this->assertSame('Tip belum datang', $receipt->fresh()->notes);

        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), $this->payload($receipt->fresh(), [], [['id' => $reagentLine->id, 'qty' => 8, 'batch_no' => 'B-1', 'expiry_date' => '2027-12-31']]))->assertSessionHas('success');
        $this->assertSame(8.0, $reagent->onHand());
        $this->assertDatabaseHas('stock_batches', ['item_id' => $reagent->id, 'batch_no' => 'B-1']);
    }

    public function test_posting_cannot_exceed_the_remaining_order_quantity(): void
    {
        $item = $this->item();
        $order = PurchaseOrder::create(['supplier_id' => Supplier::create(['name' => 'PT Medika', 'payment_terms_days' => 30])->id, 'warehouse_id' => $this->warehouse()->id, 'created_by' => $this->user(Access::GUDANG)->id]);
        $order->lines()->create(['item_id' => $item->id, 'description' => 'Barang', 'qty' => 10, 'unit' => 'unit', 'unit_price' => 1000, 'tax_rate' => 11]);
        $order->refresh()->update(['status' => 'approved']);
        $receipt = $order->receive();
        $line = $receipt->lines()->first();
        $this->actingAs($this->user(Access::GUDANG));

        $this->get(route('admin.mobile.gudang.terima.show', $receipt->id))->assertInertia(fn (Assert $p) => $p->where('receipt.lines.0.max', 10));
        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 11]]])->assertSessionHas('error');
        $this->assertSame(0.0, $item->onHand());

        $this->post(route('admin.mobile.gudang.terima.post', $receipt->id), ['lines' => [['id' => $line->id, 'qty' => 4]]])->assertSessionHas('success');
        $this->assertSame('partial', $order->fresh()->status);
        $this->assertSame(4.0, $item->onHand());
    }

    // --- Pengiriman -----------------------------------------------------------------------------------------------

    public function test_deliveries_list_and_detail_show_what_to_ship(): void
    {
        $usg = $this->item(['name' => 'USG Portabel', 'tracking' => 'serial']);
        $delivery = $this->delivery($usg, 1, ['SN-A']);
        $this->delivery($usg, 1, ['SN-B'])->update(['status' => 'shipped']);
        $this->actingAs($this->user(Access::GUDANG));

        $this->get(route('admin.mobile.gudang.kirim.index'))->assertInertia(fn (Assert $p) => $p->component('admin/m/gudang/kirim/index')->has('deliveries', 1)->where('deliveries.0.number', $delivery->number));
        $this->get(route('admin.mobile.gudang.kirim.index', ['tab' => 'terkirim']))->assertInertia(fn (Assert $p) => $p->where('tab', 'terkirim')->has('deliveries', 1));
        $this->get(route('admin.mobile.gudang.kirim.show', $delivery->id))->assertOk()->assertInertia(fn (Assert $p) => $p->component('admin/m/gudang/kirim/show')
            ->where('can_ship', true)->where('delivery.customer.name', 'RS Harapan')->where('delivery.customer.address', 'Jl. Melati 5, Bandung')
            ->where('delivery.lines.0.serials', ['SN-A'])->where('delivery.lines.0.description', 'USG Portabel'));
        $this->get(route('admin.mobile.gudang.kirim.show', 99999))->assertNotFound();
    }

    public function test_shipping_issues_stock_marks_serials_sold_and_cannot_repeat(): void
    {
        $keeper = $this->user(Access::GUDANG);
        $usg = $this->item(['tracking' => 'serial', 'warranty_months' => 12]);
        $this->draft($usg, 1, 'SN-A')->post($keeper);
        $delivery = $this->delivery($usg, 1, ['SN-A']);
        $this->assertSame(1.0, $usg->onHand());
        $this->actingAs($keeper);

        $this->post(route('admin.mobile.gudang.kirim.ship', $delivery->id))->assertSessionHas('success');
        $this->assertSame('shipped', $delivery->fresh()->status);
        $this->assertSame(0.0, $usg->onHand());
        $serial = StockSerial::where('serial_no', 'SN-A')->firstOrFail();
        $this->assertSame('sold', $serial->status);
        $this->assertNotNull($serial->warranty_until);
        $this->assertDatabaseHas('journals', ['source_key' => "delivery:{$delivery->id}"]);

        // Klik ganda: ditolak, stok tidak berkurang dua kali.
        $this->post(route('admin.mobile.gudang.kirim.ship', $delivery->id))->assertForbidden();
        $this->assertSame(0.0, $usg->onHand());
        $this->get(route('admin.mobile.gudang.kirim.show', $delivery->id))->assertInertia(fn (Assert $p) => $p->where('can_ship', false)->where('delivery.status', 'shipped'));
    }

    public function test_shipping_without_enough_stock_is_refused_with_a_message(): void
    {
        $item = $this->item();
        $delivery = $this->delivery($item, 3);
        $this->actingAs($this->user(Access::GUDANG))->post(route('admin.mobile.gudang.kirim.ship', $delivery->id))->assertSessionHas('error');
        $this->assertSame('draft', $delivery->fresh()->status);
    }

    // --- Hitungan untuk Beranda -----------------------------------------------------------------------------------

    public function test_feed_count_covers_only_work_the_user_may_do(): void
    {
        $item = $this->item();
        $this->draft($item);
        $this->draft($item)->update(['status' => 'posted']);
        $this->delivery($item);
        $this->delivery($item)->update(['status' => 'shipped']);

        $this->assertSame(2, GudangFeed::count($this->user(Access::GUDANG)));
        $this->assertSame(1, GudangFeed::count($this->user('', 'pengiriman.kelola')));
        $this->assertSame(1, GudangFeed::count($this->user('', 'stok.kelola')));
        $this->assertSame(0, GudangFeed::count($this->user('', 'stok.lihat')));
        $this->assertSame(0, GudangFeed::count($this->user(Access::TEKNISI)));
    }
}
