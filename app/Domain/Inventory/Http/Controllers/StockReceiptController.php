<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Admin\Table;
use App\Domain\Inventory\Http\Requests\StockReceiptRequest;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockReceipt;
use App\Domain\Inventory\Models\StockReceiptLine;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\Supplier;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\DocumentNumber;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class StockReceiptController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = $request->user()->can('stok.kelola');

        return Inertia::render('admin/inventory/stock-receipts/index', [
            'table' => Table::make(StockReceipt::query()->with(['warehouse', 'purchaseOrder'])->withCount('lines'), $request)
                ->search(['number', 'supplier_name', 'supplier_doc_no', 'purchaseOrder.number'])
                ->sortable(['number', 'received_on'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('warehouse_id', fn ($q, $v) => $q->where('warehouse_id', $v))
                ->map(fn (StockReceipt $r) => [
                    'id' => $r->id, 'number' => $r->number, 'received_on' => $r->received_on->toDateString(), 'warehouse' => $r->warehouse->name, 'supplier_name' => $r->supplier_name,
                    'reference' => collect([$r->purchaseOrder?->number, $r->supplier_doc_no])->filter()->implode(' · '), 'lines_count' => $r->lines_count, 'status' => $r->status,
                    'url' => $manage && $r->status === 'draft' ? route('admin.inventory.stock-receipts.edit', $r) : route('admin.inventory.stock-receipts.show', $r),
                    'post_url' => $manage && $r->status === 'draft' ? route('admin.inventory.stock-receipts.post', $r) : null,
                ])->get(),
            'filterOptions' => ['status' => StockReceipt::STATUSES, 'warehouse_id' => $this->warehouses()],
            'urls' => ['create' => $manage ? route('admin.inventory.stock-receipts.create') : null],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new StockReceipt(['received_on' => Biz::today(), 'warehouse_id' => Warehouse::default()?->id]), [['purchase_order_line_id' => null, 'item_id' => '', 'qty' => 1, 'unit_cost' => '', 'batch_no' => '', 'expiry_date' => '', 'serials' => []]]);
    }

    public function store(StockReceiptRequest $request): RedirectResponse
    {
        $receipt = DB::transaction(function () use ($request) {
            $receipt = StockReceipt::create([...$request->headerData(), 'number' => DocumentNumber::next('GR'), 'created_by' => $request->user()->id]);
            $this->saveLines($receipt, $request->lines());

            return $receipt;
        });

        return redirect()->route('admin.inventory.stock-receipts.edit', $receipt)->with('success', 'Penerimaan barang disimpan sebagai draf.');
    }

    public function show(StockReceipt $stockReceipt): Response
    {
        $stockReceipt->load(['warehouse', 'purchaseOrder', 'lines.item']);

        return Inertia::render('admin/inventory/stock-receipts/show', [
            'receipt' => [
                'number' => $stockReceipt->number, 'status' => $stockReceipt->status, 'received_on' => $stockReceipt->received_on->toDateString(), 'warehouse' => $stockReceipt->warehouse->name,
                'purchase_order' => $stockReceipt->purchaseOrder?->number, 'supplier_name' => $stockReceipt->supplier_name, 'supplier_doc_no' => $stockReceipt->supplier_doc_no, 'notes' => $stockReceipt->notes,
                'lines' => $stockReceipt->lines->map(fn (StockReceiptLine $l) => [
                    'id' => $l->id, 'item' => $l->item->name, 'qty' => $l->qty, 'unit_cost' => $l->unit_cost, 'batch_no' => $l->batch_no, 'expiry_date' => $l->expiry_date?->toDateString(), 'serials' => $l->serials ?? [],
                ])->all(),
            ],
            'urls' => ['index' => route('admin.inventory.stock-receipts.index'), 'edit' => $stockReceipt->status === 'draft' ? route('admin.inventory.stock-receipts.edit', $stockReceipt) : null],
        ]);
    }

    public function edit(StockReceipt $stockReceipt): Response|RedirectResponse
    {
        if ($stockReceipt->status !== 'draft') {
            return redirect()->route('admin.inventory.stock-receipts.show', $stockReceipt);
        }

        return $this->form($stockReceipt->load(['purchaseOrder']), $stockReceipt->lines()->get()->map(fn (StockReceiptLine $l) => [
            'purchase_order_line_id' => $l->purchase_order_line_id, 'item_id' => (string) $l->item_id, 'qty' => $l->qty, 'unit_cost' => $l->unit_cost, 'batch_no' => $l->batch_no ?? '',
            'expiry_date' => $l->expiry_date?->toDateString() ?? '', 'serials' => $l->serials ?? [],
        ])->values()->all());
    }

    public function update(StockReceiptRequest $request, StockReceipt $stockReceipt): RedirectResponse
    {
        $this->mustBeDraft($stockReceipt);
        DB::transaction(function () use ($request, $stockReceipt) {
            $stockReceipt->update($request->headerData());
            $this->saveLines($stockReceipt, $request->lines());
        });

        return redirect()->route('admin.inventory.stock-receipts.edit', $stockReceipt)->with('success', 'Penerimaan barang disimpan.');
    }

    public function destroy(StockReceipt $stockReceipt): RedirectResponse
    {
        $this->mustBeDraft($stockReceipt);
        $stockReceipt->delete();

        return redirect()->route('admin.inventory.stock-receipts.index')->with('success', 'Draf penerimaan dihapus.');
    }

    /** Barang masuk ke stok; aturannya (nomor seri, batch, sisa pesanan) ada di StockReceipt::post. */
    public function post(Request $request, StockReceipt $stockReceipt): RedirectResponse
    {
        $stockReceipt->post($request->user());

        return redirect()->route('admin.inventory.stock-receipts.show', $stockReceipt)->with('success', 'Barang masuk ke stok.');
    }

    private function mustBeDraft(StockReceipt $receipt): void
    {
        $receipt->status === 'draft' || throw new DomainException('Penerimaan sudah diposting dan terkunci.');
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function saveLines(StockReceipt $receipt, array $lines): void
    {
        $receipt->lines()->delete();
        foreach ($lines as $line) {
            $receipt->lines()->create($line);
        }
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function form(StockReceipt $receipt, array $lines): Response
    {
        return Inertia::render('admin/inventory/stock-receipts/form', [
            'receipt' => [
                'id' => $receipt->id, 'number' => $receipt->number, 'warehouse_id' => $receipt->warehouse_id ? (string) $receipt->warehouse_id : '', 'received_on' => $receipt->received_on->toDateString(),
                'supplier_name' => $receipt->supplier_name ?? '', 'supplier_doc_no' => $receipt->supplier_doc_no ?? '', 'notes' => $receipt->notes ?? '', 'purchase_order' => $receipt->purchaseOrder?->number, 'lines' => $lines,
            ],
            'items' => Item::where('is_active', true)->whereNotIn('kind', Item::NON_STOCK)->orderBy('name')->get()->map(fn (Item $i) => ['value' => (string) $i->id, 'label' => $i->name, 'tracking' => $i->tracking, 'cost' => (float) $i->avg_cost])->all(),
            'warehouses' => $this->warehouses(),
            // Saran untuk kolom pemasok; tetap boleh diketik bebas.
            'suppliers' => Supplier::where('is_active', true)->orderBy('name')->pluck('name')->all(),
            'urls' => [
                'index' => route('admin.inventory.stock-receipts.index'),
                'save' => $receipt->exists ? route('admin.inventory.stock-receipts.update', $receipt) : route('admin.inventory.stock-receipts.store'),
                'post' => $receipt->exists ? route('admin.inventory.stock-receipts.post', $receipt) : null,
                'destroy' => $receipt->exists ? route('admin.inventory.stock-receipts.destroy', $receipt) : null,
            ],
        ]);
    }

    /** @return array<int, array{value: string, label: string}> */
    private function warehouses(): array
    {
        return Warehouse::orderBy('name')->get()->map(fn (Warehouse $w) => ['value' => (string) $w->id, 'label' => $w->name])->values()->all();
    }
}
