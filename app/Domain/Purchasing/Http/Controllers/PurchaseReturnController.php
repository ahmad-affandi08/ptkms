<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\PurchaseReturnLine;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierBillLine;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Retur pembelian (nota debit) atas tagihan pemasok. Melihat butuh pembelian.lihat atau hutang.*; mencatat retur butuh hutang.kelola (rute). */
class PurchaseReturnController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/purchasing/returns/index', [
            'table' => Table::make(PurchaseReturn::query()->with(['supplier', 'bill']), $request)
                ->search(['number', 'supplier.name', 'bill.number'])
                ->sortable(['number', 'return_date', 'total'])
                ->defaultSort('return_date', 'desc')
                ->map(fn (PurchaseReturn $r) => [
                    'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'party' => $r->supplier->name, 'document' => $r->bill->number, 'total' => $r->total,
                    'applied' => $r->applied_total, 'balance' => $r->receivable_total, 'url' => route('admin.purchasing.purchase-returns.show', $r),
                ])->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        $bill = SupplierBill::query()->with(['supplier', 'lines.orderLine.item'])->findOrFail($request->integer('bill'));
        in_array($bill->status, ['open', 'hold'], true) || throw new DomainException('Hanya tagihan yang sudah dibukukan yang bisa diretur.');
        $returnable = PurchaseReturn::returnable($bill);

        return Inertia::render('admin/purchasing/returns/create', [
            'document' => ['id' => $bill->id, 'number' => $bill->number, 'party' => $bill->supplier->name, 'date' => $bill->bill_date->toDateString(), 'outstanding' => $bill->outstanding()],
            'lines' => $bill->lines->map(function (SupplierBillLine $l) use ($returnable) {
                $item = $l->orderLine?->item;
                $stocked = $item && $item->tracksStock();
                $tracked = $stocked && $item->tracking !== 'none';

                return [
                    'id' => $l->id, 'description' => $l->description, 'unit' => $l->unit, 'qty' => $l->qty, 'returnable' => $tracked ? 0.0 : $returnable[$l->id], 'unit_price' => $l->unit_price,
                    'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate,
                    'restockable' => $stocked && ! $tracked, 'restock_required' => $stocked && ! $tracked,
                    'note' => $tracked ? 'Bernomor seri/batch: keluarkan dari stok lewat Penyesuaian Stok; retur ini belum mendukung barang itu.' : null,
                ];
            })->values(),
            'warehouses' => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all(),
            'copy' => ['title' => 'Retur pembelian', 'restock' => 'Barang keluar dari gudang', 'warehouse' => 'Gudang asal', 'document' => 'Tagihan', 'party' => 'Pemasok', 'balance' => 'Sisa tagihan'],
            'urls' => ['index' => route('admin.purchasing.supplier-bills.show', $bill), 'store' => route('admin.purchasing.purchase-returns.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'integer', 'exists:supplier_bills,id'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.restock' => ['boolean'],
        ]);
        $return = PurchaseReturn::record(SupplierBill::query()->findOrFail((int) $data['invoice_id']), CarbonImmutable::parse($data['return_date']), $data['reason'], $data['lines'], $data['warehouse_id'] ?? null, $request->user());

        return redirect()->route('admin.purchasing.purchase-returns.show', $return)->with('success', "Retur {$return->number} dicatat.");
    }

    public function show(string $purchaseReturn): Response
    {
        $r = PurchaseReturn::query()->with(['supplier', 'bill', 'lines'])->findOrFail($purchaseReturn);
        $journal = Journal::query()->where('source_key', "purchase-return:{$r->id}")->first();

        return Inertia::render('admin/purchasing/returns/show', [
            'return' => [
                'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'reason' => $r->reason, 'party' => $r->supplier->name,
                'document' => $r->bill->number, 'document_url' => route('admin.purchasing.supplier-bills.show', $r->bill), 'subtotal' => $r->subtotal, 'discount_total' => $r->discount_total,
                'tax_total' => $r->tax_total, 'total' => $r->total, 'applied' => $r->applied_total, 'balance' => $r->receivable_total,
                'journal_url' => $journal ? route('admin.accounting.journals.show', $journal) : null,
            ],
            'lines' => $r->lines->map(fn (PurchaseReturnLine $l) => ['id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'restock' => $l->restock])->values(),
            'copy' => ['title' => 'Retur pembelian', 'document' => 'Tagihan', 'party' => 'Pemasok', 'applied' => 'Mengurangi sisa tagihan', 'balance' => 'Piutang ke pemasok', 'restock' => 'Keluar dari gudang'],
            'urls' => ['index' => route('admin.purchasing.purchase-returns.index')],
        ]);
    }
}
