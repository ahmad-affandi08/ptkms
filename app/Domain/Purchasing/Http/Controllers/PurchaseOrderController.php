<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Http\Requests\PurchaseOrderRequest;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseOrderLine;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Domain\Sales\Support\SalesSettings;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Pesanan pembelian. Aturan (persetujuan, penerimaan, penagihan) ada di model PurchaseOrder dan SupplierBill; di sini hanya dipanggil. */
class PurchaseOrderController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/purchasing/purchase-orders/index', [
            'table' => Table::make(PurchaseOrder::query()->visibleTo($user)->with('supplier'), $request)
                ->search(['number', 'subject', 'supplier.name'])
                ->sortable(['number', 'order_date', 'expected_date', 'total'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('supplier_id', fn ($q, $v) => $q->where('supplier_id', $v))
                ->map(fn (PurchaseOrder $o) => [
                    'id' => $o->id, 'number' => $o->number, 'subject' => $o->subject, 'supplier' => $o->supplier->name, 'order_date' => $o->order_date->toDateString(),
                    'expected_date' => $o->expected_date?->toDateString(), 'late' => in_array($o->status, ['approved', 'partial'], true) && (bool) $o->expected_date?->lt(Biz::today()),
                    'total' => $o->total, 'currency' => $o->currency, 'status' => $o->status, 'url' => route('admin.purchasing.purchase-orders.show', $o),
                ])->get(),
            'filterOptions' => ['status' => PurchaseOrder::STATUSES, 'supplier_id' => $this->suppliers(false)],
            'urls' => ['create' => $user->can('pembelian.kelola') ? route('admin.purchasing.purchase-orders.create') : null],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new PurchaseOrder(['order_date' => Biz::today(), 'warehouse_id' => Warehouse::default()?->id, 'terms' => PurchaseSettings::get('terms')]), [
            ['item_id' => '', 'description' => '', 'qty' => 1, 'unit' => 'unit', 'unit_price' => '', 'discount_pct' => 0, 'tax_rate' => (float) SalesSettings::get('ppn_rate')],
        ]);
    }

    public function store(PurchaseOrderRequest $request): RedirectResponse
    {
        $order = DB::transaction(function () use ($request) {
            $order = PurchaseOrder::create([...$request->headerData(), 'created_by' => $request->user()->id]);
            $this->saveLines($order, $request->lines());

            return $order;
        });

        return redirect()->route('admin.purchasing.purchase-orders.show', $order)->with('success', 'Pesanan pembelian dibuat.');
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        $user = $request->user();
        $o = $purchaseOrder->load(['supplier', 'warehouse', 'creator', 'approver', 'lines', 'receipts', 'bills']);
        $manage = $user->can('pembelian.kelola');
        $stock = $user->canAny(['stok.kelola', 'stok.lihat']);

        return Inertia::render('admin/purchasing/purchase-orders/show', [
            'order' => [
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'subject' => $o->subject, 'supplier' => $o->supplier->name, 'warehouse' => $o->warehouse->name,
                'order_date' => $o->order_date->toDateString(), 'expected_date' => $o->expected_date?->toDateString(), 'creator' => $o->creator?->name, 'approver' => $o->approver?->name,
                'approved_at' => $o->approved_at?->toDateTimeString(), 'approval_note' => $o->approval_note, 'terms' => $o->terms, 'notes' => $o->notes,
                'currency' => $o->currency, 'exchange_rate' => $o->exchange_rate, 'subtotal' => $o->subtotal, 'discount_total' => $o->discount_total, 'tax_total' => $o->tax_total, 'total' => $o->total,
                'lines' => $o->lines->map(fn (PurchaseOrderLine $l) => [
                    'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate,
                    'line_total' => $l->line_total, 'qty_received' => $l->qty_received, 'qty_billed' => $l->qty_billed,
                ])->all(),
                'receipts' => $o->receipts->map(fn (StockReceipt $r) => [
                    'id' => $r->id, 'number' => $r->number, 'status' => $r->status, 'received_on' => $r->received_on->toDateString(),
                    'url' => $stock ? route('admin.inventory.stock-receipts.'.($r->status === 'draft' && $user->can('stok.kelola') ? 'edit' : 'show'), $r) : null,
                ])->all(),
                'bills' => $o->bills->map(fn (SupplierBill $b) => [
                    'id' => $b->id, 'number' => $b->number, 'supplier_invoice_no' => $b->supplier_invoice_no, 'total' => $b->total, 'currency' => $b->currency, 'status' => $b->paymentStatus(),
                    'url' => route('admin.purchasing.supplier-bills.show', $b),
                ])->all(),
            ],
            'abilities' => [
                'edit' => $manage && $o->status === 'draft', 'submit' => $manage && $o->status === 'draft', 'decide' => $o->canDecideBy($user),
                'receive' => $manage && in_array($o->status, ['approved', 'partial'], true), 'bill' => $user->can('hutang.kelola') && in_array($o->status, ['partial', 'received', 'closed'], true),
                'close' => $manage && $o->status === 'partial', 'cancel' => $manage && in_array($o->status, ['draft', 'pending_approval', 'approved'], true), 'pdf' => $o->status !== 'draft',
            ],
            'submit_hint' => $o->needsApproval() ? 'Nilai di atas batas: pesanan menunggu persetujuan, kecuali Anda berwenang menyetujuinya.' : 'Nilai di bawah batas persetujuan: pesanan langsung disetujui.',
            'urls' => [
                'index' => route('admin.purchasing.purchase-orders.index'), 'edit' => route('admin.purchasing.purchase-orders.edit', $o), 'submit' => route('admin.purchasing.purchase-orders.submit', $o),
                'approve' => route('admin.purchasing.purchase-orders.approve', $o), 'send_back' => route('admin.purchasing.purchase-orders.send-back', $o), 'receive' => route('admin.purchasing.purchase-orders.receive', $o),
                'bill' => route('admin.purchasing.purchase-orders.bill', $o), 'close' => route('admin.purchasing.purchase-orders.close', $o), 'cancel' => route('admin.purchasing.purchase-orders.cancel', $o),
                'pdf' => route('documents.pdf', ['type' => 'purchase', 'id' => $o->id]),
            ],
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): Response|RedirectResponse
    {
        if ($purchaseOrder->status !== 'draft') {
            return redirect()->route('admin.purchasing.purchase-orders.show', $purchaseOrder);
        }

        return $this->form($purchaseOrder, $purchaseOrder->lines->map(fn (PurchaseOrderLine $l) => [
            'item_id' => (string) $l->item_id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate,
        ])->values()->all());
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $purchaseOrder->status === 'draft' || throw new DomainException('Pesanan yang sudah diajukan tidak bisa diubah.');
        DB::transaction(function () use ($request, $purchaseOrder) {
            $purchaseOrder->update($request->headerData());
            $this->saveLines($purchaseOrder, $request->lines());
        });

        return redirect()->route('admin.purchasing.purchase-orders.show', $purchaseOrder)->with('success', 'Pesanan disimpan.');
    }

    public function submit(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $purchaseOrder->submit($request->user());

        return back()->with('success', 'Pesanan diajukan.');
    }

    public function approve(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $purchaseOrder->approve($request->user(), $data['note'] ?? null);

        return back()->with('success', 'Pesanan disetujui.');
    }

    public function sendBack(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $purchaseOrder->sendBack($request->user(), $data['note']);

        return back()->with('success', 'Dikembalikan ke pembuat.');
    }

    /** Membuat draf penerimaan barang berisi sisa pesanan, lalu membuka layarnya. */
    public function receive(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $receipt = $purchaseOrder->receive();

        return redirect()->route('admin.inventory.stock-receipts.edit', $receipt)->with('success', 'Draf penerimaan barang dibuat dari sisa pesanan.');
    }

    public function bill(Request $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $data = $request->validate(['supplier_invoice_no' => ['required', 'string', 'max:80']]);
        SupplierBill::where('supplier_id', $purchaseOrder->supplier_id)->where('supplier_invoice_no', $data['supplier_invoice_no'])->exists()
            && throw new DomainException('Nomor faktur ini sudah dicatat untuk pemasok yang sama.');
        $bill = SupplierBill::fromOrder($purchaseOrder, $data['supplier_invoice_no'], $request->user());

        return redirect()->route('admin.purchasing.supplier-bills.edit', $bill)->with('success', 'Draf tagihan pemasok dibuat.');
    }

    public function close(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $purchaseOrder->close();

        return back()->with('success', 'Pesanan ditutup.');
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $purchaseOrder->cancel();

        return back()->with('success', 'Pesanan dibatalkan.');
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function saveLines(PurchaseOrder $order, array $lines): void
    {
        $order->lines()->delete();
        foreach ($lines as $sort => $line) {
            $order->lines()->create([...$line, 'sort' => $sort]);
        }
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function form(PurchaseOrder $order, array $lines): Response
    {
        $ppn = (float) SalesSettings::get('ppn_rate');

        return Inertia::render('admin/purchasing/purchase-orders/form', [
            'order' => [
                'id' => $order->id, 'number' => $order->number, 'supplier_id' => $order->supplier_id ? (string) $order->supplier_id : '', 'warehouse_id' => $order->warehouse_id ? (string) $order->warehouse_id : '',
                'subject' => $order->subject ?? '', 'order_date' => $order->order_date->toDateString(), 'expected_date' => $order->expected_date?->toDateString() ?? '',
                'terms' => $order->terms ?? '', 'notes' => $order->notes ?? '', 'lines' => $lines,
                'currency' => $order->currency ?: Fx::BASE, 'exchange_rate' => $order->exchange_rate && $order->currency !== Fx::BASE ? (float) $order->exchange_rate : '',
            ],
            'currencies' => Fx::options(),
            'rates' => Fx::latest(),
            'suppliers' => $this->suppliers(true),
            'warehouses' => Warehouse::orderBy('name')->get()->map(fn (Warehouse $w) => ['value' => (string) $w->id, 'label' => $w->name])->all(),
            'items' => Item::where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->with('brand')->orderBy('name')->get()->map(fn (Item $i) => [
                'value' => (string) $i->id, 'label' => $i->name, 'description' => trim($i->name.' '.$i->brand?->name.' '.$i->model), 'unit' => $i->unit, 'cost' => (float) $i->avg_cost, 'tax_rate' => $i->tax_exempt ? 0 : $ppn,
            ])->all(),
            'ppn_rate' => $ppn,
            'approval_threshold' => (float) PurchaseSettings::get('po_approval_threshold'),
            'urls' => [
                'index' => route('admin.purchasing.purchase-orders.index'),
                'save' => $order->exists ? route('admin.purchasing.purchase-orders.update', $order) : route('admin.purchasing.purchase-orders.store'),
            ],
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    private function suppliers(bool $activeOnly): array
    {
        return Supplier::when($activeOnly, fn ($q) => $q->where('is_active', true))->orderBy('name')->get()->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->name])->values()->all();
    }
}
