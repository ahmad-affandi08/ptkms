<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Journal;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoiceLine;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Models\SalesReturnLine;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Retur penjualan (nota kredit). Daftar dan detail mengikuti pembatasan faktur; mencatat retur butuh `faktur.kelola` (rute). */
class SalesReturnController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/returns/index', [
            'table' => Table::make(SalesReturn::query()->whereHas('invoice', fn ($q) => $q->visibleTo($user))->with(['customer', 'invoice']), $request)
                ->search(['number', 'customer.name', 'invoice.number'])
                ->sortable(['number', 'return_date', 'total'])
                ->defaultSort('return_date', 'desc')
                ->map(fn (SalesReturn $r) => [
                    'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'party' => $r->customer->name, 'document' => $r->invoice->number, 'total' => $r->total,
                    'applied' => $r->applied_total, 'balance' => $r->deposit_total, 'url' => route('admin.sales.sales-returns.show', $r),
                ])->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        $invoice = Invoice::visibleTo($request->user())->with(['customer', 'lines'])->findOrFail($request->integer('invoice'));
        $invoice->status === 'issued' || throw new DomainException('Faktur dibatalkan; tidak bisa diretur.');
        $returnable = SalesReturn::returnable($invoice);

        return Inertia::render('admin/sales/returns/create', [
            'document' => ['id' => $invoice->id, 'number' => $invoice->number, 'party' => $invoice->customer->name, 'date' => $invoice->invoice_date->toDateString(), 'outstanding' => $invoice->outstanding()],
            'lines' => $invoice->lines->map(function (InvoiceLine $l) use ($returnable) {
                $item = $l->sales_order_line_id ? SalesOrderLine::query()->find($l->sales_order_line_id)?->item()->first() : null;
                $stocked = $item && $item->tracksStock();

                return [
                    'id' => $l->id, 'description' => $l->description, 'unit' => $l->unit, 'qty' => $l->qty, 'returnable' => $returnable[$l->id], 'unit_price' => $l->unit_price,
                    'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate,
                    'restockable' => $stocked && $item->tracking === 'none', 'restock_required' => false,
                    'note' => $stocked && $item->tracking !== 'none' ? 'Bernomor seri/batch: catat barang kembalinya lewat Penerimaan Barang atau Penyesuaian Stok.' : null,
                ];
            })->values(),
            'warehouses' => Warehouse::query()->orderBy('name')->pluck('name', 'id')->all(),
            'copy' => ['title' => 'Retur penjualan', 'restock' => 'Barang kembali ke gudang', 'warehouse' => 'Gudang tujuan', 'document' => 'Faktur', 'party' => 'Pelanggan', 'balance' => 'Sisa tagihan'],
            'urls' => ['index' => route('admin.sales.invoices.show', $invoice), 'store' => route('admin.sales.sales-returns.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'invoice_id' => ['required', 'integer'],
            'return_date' => ['required', 'date'],
            'reason' => ['required', 'string', 'max:255'],
            'warehouse_id' => ['nullable', 'integer', 'exists:warehouses,id'],
            'lines' => ['required', 'array'],
            'lines.*.qty' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'lines.*.restock' => ['boolean'],
        ]);
        $invoice = Invoice::visibleTo($request->user())->findOrFail((int) $data['invoice_id']);
        $return = SalesReturn::record($invoice, CarbonImmutable::parse($data['return_date']), $data['reason'], $data['lines'], $data['warehouse_id'] ?? null, $request->user());

        return redirect()->route('admin.sales.sales-returns.show', $return)->with('success', "Retur {$return->number} dicatat.");
    }

    public function show(Request $request, string $salesReturn): Response
    {
        $r = SalesReturn::query()->whereHas('invoice', fn ($q) => $q->visibleTo($request->user()))->with(['customer', 'invoice', 'lines'])->findOrFail($salesReturn);
        $journal = Journal::query()->where('source_key', "sales-return:{$r->id}")->first();

        return Inertia::render('admin/sales/returns/show', [
            'return' => [
                'id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'reason' => $r->reason, 'party' => $r->customer->name,
                'document' => $r->invoice->number, 'document_url' => route('admin.sales.invoices.show', $r->invoice), 'subtotal' => $r->subtotal, 'discount_total' => $r->discount_total,
                'tax_total' => $r->tax_total, 'total' => $r->total, 'applied' => $r->applied_total, 'balance' => $r->deposit_total,
                'journal_url' => $journal ? route('admin.accounting.journals.show', $journal) : null,
            ],
            'lines' => $r->lines->map(fn (SalesReturnLine $l) => ['id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'line_total' => $l->line_total, 'restock' => $l->restock])->values(),
            'copy' => ['title' => 'Retur penjualan', 'document' => 'Faktur', 'party' => 'Pelanggan', 'applied' => 'Mengurangi sisa tagihan', 'balance' => 'Saldo kredit pelanggan', 'restock' => 'Kembali ke gudang'],
            'urls' => ['index' => route('admin.sales.sales-returns.index')],
        ]);
    }
}
