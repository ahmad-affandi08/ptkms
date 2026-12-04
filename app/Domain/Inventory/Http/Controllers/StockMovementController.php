<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Admin\Table;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\StockMovement;
use App\Domain\Inventory\Models\Warehouse;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Buku besar stok: hanya baca. */
class StockMovementController extends Controller
{
    public function __invoke(Request $request): Response
    {
        return Inertia::render('admin/inventory/stock-movements/index', [
            'table' => Table::make(StockMovement::query()->with(['item', 'warehouse', 'batch', 'serial', 'user', 'source']), $request)
                ->search(['item.name', 'item.sku'])
                ->sortable(['moved_at', 'qty'])
                ->defaultSort('id', 'desc')
                ->filter('item_id', fn ($q, $v) => $q->where('item_id', $v))
                ->filter('warehouse_id', fn ($q, $v) => $q->where('warehouse_id', $v))
                ->filter('type', fn ($q, $v) => $q->where('type', $v))
                ->map(fn (StockMovement $m) => [
                    'id' => $m->id, 'moved_at' => $m->moved_at->toDateTimeString(), 'item' => $m->item->name, 'type' => $m->type, 'qty' => $m->qty,
                    'warehouse' => $m->warehouse->name, 'document' => $m->source?->getAttribute('number'), 'batch' => $m->batch?->batch_no, 'serial' => $m->serial?->serial_no, 'user' => $m->user?->name,
                ])->get(),
            'filterOptions' => [
                'item_id' => Item::orderBy('name')->get(['id', 'name'])->map(fn (Item $i) => ['value' => (string) $i->id, 'label' => $i->name])->all(),
                'warehouse_id' => Warehouse::orderBy('name')->get(['id', 'name'])->map(fn (Warehouse $w) => ['value' => (string) $w->id, 'label' => $w->name])->all(),
                'type' => StockMovement::TYPES,
            ],
        ]);
    }
}
