<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Admin\Table;
use App\Domain\Inventory\Http\Requests\StockAdjustmentRequest;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockAdjustment;
use App\Domain\Inventory\Models\StockAdjustmentLine;
use App\Domain\Inventory\Models\StockBatch;
use App\Domain\Inventory\Models\Warehouse;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\DocumentNumber;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Penyesuaian hasil opname untuk barang tanpa nomor seri. */
class StockAdjustmentController extends Controller
{
    private const STATUSES = ['draft' => 'Draf', 'posted' => 'Diposting'];

    public function index(Request $request): Response
    {
        return Inertia::render('admin/inventory/stock-adjustments/index', [
            'table' => Table::make(StockAdjustment::query()->with('warehouse'), $request)
                ->search(['number', 'reason'])
                ->sortable(['number', 'adjusted_on'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (StockAdjustment $a) => [
                    'id' => $a->id, 'number' => $a->number, 'adjusted_on' => $a->adjusted_on->toDateString(), 'warehouse' => $a->warehouse->name, 'reason' => $a->reason, 'status' => $a->status,
                    'url' => route('admin.inventory.stock-adjustments.'.($a->status === 'draft' ? 'edit' : 'show'), $a),
                    'post_url' => $a->status === 'draft' ? route('admin.inventory.stock-adjustments.post', $a) : null,
                ])->get(),
            'filterOptions' => ['status' => self::STATUSES],
            'urls' => ['create' => route('admin.inventory.stock-adjustments.create')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new StockAdjustment(['adjusted_on' => Biz::today(), 'warehouse_id' => Warehouse::default()?->id]), [['item_id' => '', 'batch_id' => '', 'qty_diff' => '']]);
    }

    public function store(StockAdjustmentRequest $request): RedirectResponse
    {
        $adjustment = DB::transaction(function () use ($request) {
            $adjustment = StockAdjustment::create([...$request->safe()->except('lines'), 'number' => DocumentNumber::next('ADJ'), 'created_by' => $request->user()->id]);
            $this->saveLines($adjustment, $request->lines());

            return $adjustment;
        });

        return redirect()->route('admin.inventory.stock-adjustments.edit', $adjustment)->with('success', 'Penyesuaian disimpan sebagai draf.');
    }

    public function show(StockAdjustment $stockAdjustment): Response
    {
        $stockAdjustment->load(['warehouse', 'lines.item', 'lines.batch']);

        return Inertia::render('admin/inventory/stock-adjustments/show', [
            'adjustment' => [
                'number' => $stockAdjustment->number, 'status' => $stockAdjustment->status, 'adjusted_on' => $stockAdjustment->adjusted_on->toDateString(), 'warehouse' => $stockAdjustment->warehouse->name,
                'reason' => $stockAdjustment->reason,
                'lines' => $stockAdjustment->lines->map(fn (StockAdjustmentLine $l) => ['id' => $l->id, 'item' => $l->item->name, 'batch' => $l->batch?->batch_no, 'qty_diff' => $l->qty_diff])->all(),
            ],
            'urls' => ['index' => route('admin.inventory.stock-adjustments.index'), 'edit' => $stockAdjustment->status === 'draft' ? route('admin.inventory.stock-adjustments.edit', $stockAdjustment) : null],
        ]);
    }

    public function edit(StockAdjustment $stockAdjustment): Response|RedirectResponse
    {
        if ($stockAdjustment->status !== 'draft') {
            return redirect()->route('admin.inventory.stock-adjustments.show', $stockAdjustment);
        }

        return $this->form($stockAdjustment, $stockAdjustment->lines()->get()->map(fn (StockAdjustmentLine $l) => [
            'item_id' => (string) $l->item_id, 'batch_id' => $l->batch_id ? (string) $l->batch_id : '', 'qty_diff' => $l->qty_diff,
        ])->values()->all());
    }

    public function update(StockAdjustmentRequest $request, StockAdjustment $stockAdjustment): RedirectResponse
    {
        $this->mustBeDraft($stockAdjustment);
        DB::transaction(function () use ($request, $stockAdjustment) {
            $stockAdjustment->update($request->safe()->except('lines'));
            $this->saveLines($stockAdjustment, $request->lines());
        });

        return redirect()->route('admin.inventory.stock-adjustments.edit', $stockAdjustment)->with('success', 'Penyesuaian disimpan.');
    }

    public function destroy(StockAdjustment $stockAdjustment): RedirectResponse
    {
        $this->mustBeDraft($stockAdjustment);
        $stockAdjustment->delete();

        return redirect()->route('admin.inventory.stock-adjustments.index')->with('success', 'Draf penyesuaian dihapus.');
    }

    public function post(Request $request, StockAdjustment $stockAdjustment): RedirectResponse
    {
        $stockAdjustment->post($request->user());

        return redirect()->route('admin.inventory.stock-adjustments.show', $stockAdjustment)->with('success', 'Stok disesuaikan.');
    }

    private function mustBeDraft(StockAdjustment $adjustment): void
    {
        $adjustment->status === 'draft' || throw new DomainException('Penyesuaian sudah diposting dan terkunci.');
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function saveLines(StockAdjustment $adjustment, array $lines): void
    {
        $adjustment->lines()->delete();
        foreach ($lines as $line) {
            $adjustment->lines()->create($line);
        }
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function form(StockAdjustment $adjustment, array $lines): Response
    {
        $items = Item::whereNotIn('kind', Item::NON_STOCK)->where('tracking', '!=', 'serial')->orderBy('name')->get();

        return Inertia::render('admin/inventory/stock-adjustments/form', [
            'adjustment' => [
                'id' => $adjustment->id, 'number' => $adjustment->number, 'warehouse_id' => $adjustment->warehouse_id ? (string) $adjustment->warehouse_id : '',
                'adjusted_on' => $adjustment->adjusted_on->toDateString(), 'reason' => $adjustment->reason ?? '', 'lines' => $lines,
            ],
            'items' => $items->map(fn (Item $i) => ['value' => (string) $i->id, 'label' => $i->name, 'tracking' => $i->tracking])->all(),
            'batches' => StockBatch::whereIn('item_id', $items->where('tracking', 'batch')->pluck('id'))->orderBy('batch_no')->get()->groupBy('item_id')
                ->map(fn ($rows) => $rows->map(fn (StockBatch $b) => ['value' => (string) $b->id, 'label' => $b->batch_no])->values()->all())->all(),
            'warehouses' => Warehouse::orderBy('name')->get()->map(fn (Warehouse $w) => ['value' => (string) $w->id, 'label' => $w->name])->all(),
            'urls' => [
                'index' => route('admin.inventory.stock-adjustments.index'),
                'save' => $adjustment->exists ? route('admin.inventory.stock-adjustments.update', $adjustment) : route('admin.inventory.stock-adjustments.store'),
                'post' => $adjustment->exists ? route('admin.inventory.stock-adjustments.post', $adjustment) : null,
                'destroy' => $adjustment->exists ? route('admin.inventory.stock-adjustments.destroy', $adjustment) : null,
            ],
        ]);
    }
}
