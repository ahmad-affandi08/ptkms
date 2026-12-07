<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Http\Requests\DeliveryOrderRequest;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\DeliveryOrderLine;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\SalesOrder;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DeliveryOrderController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/delivery-orders/index', [
            'table' => Table::make(DeliveryOrder::visibleTo($user)->with(['order.customer', 'warehouse']), $request)
                ->search(['number', 'order.number'])
                ->sortable(['number', 'delivery_date', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (DeliveryOrder $d) => [
                    'id' => $d->id, 'number' => $d->number, 'order' => $d->order->number, 'customer' => $d->order->customer->name, 'delivery_date' => $d->delivery_date->toDateString(),
                    'warehouse' => $d->warehouse->name, 'status' => $d->status, 'url' => route('admin.sales.delivery-orders.show', $d), ...$this->links($d, $request),
                ]),
            'filterOptions' => ['status' => DeliveryOrder::STATUSES],
            'urls' => ['create' => $user->can('pengiriman.kelola') ? route('admin.sales.delivery-orders.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->abortUnless($request->user()->can('pengiriman.kelola'));

        return $this->form($request, null);
    }

    public function store(DeliveryOrderRequest $request): RedirectResponse
    {
        $delivery = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $delivery = DeliveryOrder::create(collect($data)->except('lines')->all());
            $this->syncLines($delivery, $data['lines']);

            return $delivery;
        });

        return redirect()->route('admin.sales.delivery-orders.show', $delivery)->with('success', 'Surat jalan dibuat sebagai draf.');
    }

    public function show(Request $request, string $delivery): Response
    {
        $user = $request->user();
        $d = DeliveryOrder::visibleTo($user)->with(['order.customer', 'warehouse', 'lines.orderLine', 'lines.batch'])->findOrFail($delivery);

        return Inertia::render('admin/sales/delivery-orders/show', [
            'delivery' => [
                'id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'delivery_date' => $d->delivery_date->toDateString(), 'warehouse' => $d->warehouse->name,
                'carrier' => $d->carrier, 'vehicle_no' => $d->vehicle_no, 'driver' => $d->driver, 'received_by' => $d->received_by, 'notes' => $d->notes,
                'customer' => $d->order->customer->name, 'order' => ['number' => $d->order->number, 'url' => SalesOrder::visibleTo($user)->whereKey($d->sales_order_id)->exists() ? route('admin.sales.sales-orders.show', $d->order) : null],
            ],
            'lines' => $d->lines->map(fn (DeliveryOrderLine $l) => [
                'id' => $l->id, 'description' => $l->orderLine->description, 'qty' => $l->qty, 'unit' => $l->orderLine->unit,
                'batch' => $l->batch ? $l->batch->batch_no.($l->batch->expiry_date ? ' (exp '.$l->batch->expiry_date->format('d M Y').')' : '') : null,
                'serials' => $l->serials ?? [],
            ])->values(),
            'urls' => ['index' => route('admin.sales.delivery-orders.index'), 'pdf' => route('documents.pdf', ['type' => 'delivery', 'id' => $d->id]), 'bast' => route('documents.pdf', ['type' => 'bast', 'id' => $d->id]), ...$this->links($d, $request)],
        ]);
    }

    public function edit(Request $request, string $delivery): Response
    {
        $d = DeliveryOrder::visibleTo($request->user())->findOrFail($delivery);
        $this->abortUnless($d->status === 'draft' && $request->user()->can('pengiriman.kelola'));

        return $this->form($request, $d->load('lines'));
    }

    public function update(DeliveryOrderRequest $request, string $delivery): RedirectResponse
    {
        $d = DeliveryOrder::visibleTo($request->user())->findOrFail($delivery);
        $this->abortUnless($d->status === 'draft');

        DB::transaction(function () use ($request, $d) {
            $data = $request->validated();
            $d->update(collect($data)->except('lines')->all());
            $d->lines()->delete();
            $this->syncLines($d, $data['lines']);
        });

        return redirect()->route('admin.sales.delivery-orders.show', $d)->with('success', 'Surat jalan disimpan.');
    }

    public function destroy(Request $request, string $delivery): RedirectResponse
    {
        $d = DeliveryOrder::visibleTo($request->user())->findOrFail($delivery);
        $this->abortUnless($d->status === 'draft' && $request->user()->can('pengiriman.kelola'));
        $d->delete();

        return redirect()->route('admin.sales.delivery-orders.index')->with('success', 'Surat jalan dihapus.');
    }

    public function ship(Request $request, string $delivery): RedirectResponse
    {
        $d = DeliveryOrder::visibleTo($request->user())->findOrFail($delivery);
        $this->abortUnless($d->status === 'draft' && $request->user()->can('pengiriman.kelola'));
        $d->ship($request->user());

        return back()->with('success', 'Surat jalan terkirim, stok berkurang');
    }

    public function invoice(Request $request, string $delivery): RedirectResponse
    {
        $d = DeliveryOrder::visibleTo($request->user())->findOrFail($delivery);
        $this->abortUnless($d->status === 'shipped' && $request->user()->can('faktur.kelola'));

        return redirect()->route('admin.sales.invoices.show', Invoice::fromDelivery($d, $request->user()))->with('success', 'Faktur dibuat.');
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function syncLines(DeliveryOrder $delivery, array $lines): void
    {
        foreach ($lines as $line) {
            $delivery->lines()->create([
                'sales_order_line_id' => $line['sales_order_line_id'], 'qty' => $line['qty'], 'batch_id' => $line['batch_id'] ?? null,
                'serials' => array_values(array_filter(array_map('trim', $line['serials'] ?? []))) ?: null,
            ]);
        }
    }

    /** @return array<string, string|null> */
    private function links(DeliveryOrder $d, Request $request): array
    {
        $user = $request->user();
        $draft = $d->status === 'draft' && $user->can('pengiriman.kelola');

        return [
            'edit_url' => $draft ? route('admin.sales.delivery-orders.edit', $d) : null,
            'delete_url' => $draft ? route('admin.sales.delivery-orders.destroy', $d) : null,
            'ship_url' => $draft ? route('admin.sales.delivery-orders.ship', $d) : null,
            'invoice_url' => $d->status === 'shipped' && $user->can('faktur.kelola') ? route('admin.sales.delivery-orders.invoice', $d) : null,
            'pdf_url' => route('documents.pdf', ['type' => 'delivery', 'id' => $d->id]),
        ];
    }

    private function form(Request $request, ?DeliveryOrder $delivery): Response
    {
        $user = $request->user();
        $orders = SalesOrder::visibleTo($user)->with('customer')->where(fn ($q) => $q->whereIn('status', ['confirmed', 'partial'])->when($delivery, fn ($w) => $w->orWhere('id', $delivery?->sales_order_id)))
            ->with('lines.item')->orderByDesc('id')->get();
        $itemIds = $orders->flatMap->lines->where('item.tracking', 'batch')->pluck('item_id')->unique();
        $batches = StockBatch::whereIn('item_id', $itemIds)->orderBy('expiry_date')->get()->groupBy('item_id');
        $requested = $request->integer('order');
        $orderLines = [];
        foreach ($orders as $o) {
            foreach ($o->lines as $l) {
                $orderLines[$o->id][] = [
                    'id' => $l->id, 'description' => $l->description, 'unit' => $l->unit, 'remaining' => $l->remainingToDeliver(), 'tracking' => $l->item_id ? $l->item->tracking : 'none',
                    'batches' => collect($batches[$l->item_id] ?? [])->map(fn (StockBatch $b) => ['value' => (string) $b->id, 'label' => $b->batch_no.($b->expiry_date ? ' (exp '.$b->expiry_date->format('d M Y').')' : '')])->values(),
                ];
            }
        }

        return Inertia::render('admin/sales/delivery-orders/form', [
            'delivery' => $delivery ? [
                ...$delivery->only(['sales_order_id', 'warehouse_id', 'carrier', 'vehicle_no', 'driver', 'received_by', 'notes']), 'delivery_date' => $delivery->delivery_date->toDateString(),
                'lines' => $delivery->lines->map(fn (DeliveryOrderLine $l) => ['sales_order_line_id' => $l->sales_order_line_id, 'qty' => $l->qty, 'batch_id' => $l->batch_id, 'serials' => $l->serials ?? []])->values(),
            ] : null,
            'defaults' => [
                'sales_order_id' => $orders->contains('id', $requested) ? $requested : '', 'warehouse_id' => Warehouse::default()->id ?? '', 'delivery_date' => Biz::today()->toDateString(),
            ],
            'options' => [
                'orders' => $orders->map(fn (SalesOrder $o) => ['value' => (string) $o->id, 'label' => "{$o->number} · {$o->customer->name}"])->values(),
                'warehouses' => Warehouse::orderBy('name')->pluck('name', 'id')->all(),
            ],
            'orderLines' => $orderLines,
            'urls' => [
                'submit' => $delivery ? route('admin.sales.delivery-orders.update', $delivery) : route('admin.sales.delivery-orders.store'),
                'index' => route('admin.sales.delivery-orders.index'),
            ],
        ]);
    }
}
