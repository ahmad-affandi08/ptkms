<?php

namespace App\Domain\Inventory\Http\Controllers;

use App\Admin\Table;
use App\Domain\Inventory\Http\Requests\WarehouseRequest;
use App\Domain\Inventory\Models\Warehouse;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Gudang tidak dihapus (riwayat stok memakainya). */
class WarehouseController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/inventory/warehouses/index', [
            'table' => Table::make(Warehouse::query(), $request)->search(['code', 'name', 'address'])->sortable(['code', 'name'])->defaultSort('name', 'asc')
                ->map(fn (Warehouse $w) => ['id' => $w->id, 'code' => $w->code, 'name' => $w->name, 'address' => $w->address, 'is_default' => $w->is_default, 'url' => route('admin.inventory.warehouses.edit', $w)])->get(),
            'urls' => ['create' => route('admin.inventory.warehouses.create')],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new Warehouse(['is_default' => false]));
    }

    public function store(WarehouseRequest $request): RedirectResponse
    {
        Warehouse::create($request->validated());

        return redirect()->route('admin.inventory.warehouses.index')->with('success', 'Gudang ditambahkan.');
    }

    public function edit(Warehouse $warehouse): Response
    {
        return $this->form($warehouse);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse): RedirectResponse
    {
        $warehouse->update($request->validated());

        return redirect()->route('admin.inventory.warehouses.index')->with('success', 'Gudang disimpan.');
    }

    private function form(Warehouse $warehouse): Response
    {
        return Inertia::render('admin/inventory/warehouses/form', [
            'warehouse' => ['name' => $warehouse->name ?? '', 'code' => $warehouse->code ?? '', 'address' => $warehouse->address ?? '', 'is_default' => (bool) $warehouse->is_default],
            'urls' => ['index' => route('admin.inventory.warehouses.index'), 'save' => $warehouse->exists ? route('admin.inventory.warehouses.update', $warehouse) : route('admin.inventory.warehouses.store')],
        ]);
    }
}
