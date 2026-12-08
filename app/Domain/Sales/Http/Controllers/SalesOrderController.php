<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Domain\Sales\SalesServiceProvider as Sales;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pesanan dibuat dari penawaran yang diterima (Penawaran › Diterima pelanggan), supaya batas diskon tidak terlewati. */
class SalesOrderController extends SalesController
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/sales/sales-orders/index', [
            'table' => Table::make(SalesOrder::visibleTo($request->user())->with(['customer', 'owner']), $request)
                ->search(['number', 'customer_po_no', 'customer.name'])
                ->sortable(['number', 'total', 'order_date', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (SalesOrder $o) => [
                    'id' => $o->id, 'number' => $o->number, 'po' => $o->customer_po_no, 'customer' => $o->customer->name, 'total' => $o->total, 'currency' => $o->currency, 'status' => $o->status,
                    'order_date' => $o->order_date->toDateString(), 'owner' => $o->owner?->name, 'url' => route('admin.sales.sales-orders.show', $o),
                ]),
            'filterOptions' => ['status' => SalesOrder::STATUSES],
        ]);
    }

    public function show(Request $request, string $order): Response
    {
        $user = $request->user();
        $o = SalesOrder::visibleTo($user)->with(['customer', 'owner', 'quotation', 'lines', 'deliveries', 'invoices'])->findOrFail($order);
        $open = in_array($o->status, ['confirmed', 'partial'], true);

        return Inertia::render('admin/sales/sales-orders/show', [
            'order' => [
                'id' => $o->id, 'number' => $o->number, 'status' => $o->status, 'order_date' => $o->order_date->toDateString(),
                'customer_po_no' => $o->customer_po_no, 'customer_po_date' => $o->customer_po_date?->toDateString(), 'delivery_address' => $o->delivery_address, 'notes' => $o->notes,
                'customer' => $o->customer->name, 'owner' => $o->owner?->name,
                'quotation' => $o->quotation ? ['number' => $o->quotation->number, 'url' => Quotation::visibleTo($user)->whereKey($o->quotation_id)->exists() ? route('admin.sales.quotations.show', $o->quotation) : null] : null,
                'currency' => $o->currency, 'exchange_rate' => $o->exchange_rate, 'subtotal' => $o->subtotal, 'discount_total' => $o->discount_total, 'tax_total' => $o->tax_total, 'total' => $o->total,
                'credit_warning' => $o->status === 'confirmed' ? SalesOrder::creditProblem($o->customer, $o->toBase($o->total)) : null,
            ],
            'lines' => $o->lines->map(fn (SalesOrderLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'qty_delivered' => $l->qty_delivered, 'qty_invoiced' => $l->qty_invoiced,
                'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'line_total' => $l->line_total,
            ])->values(),
            'deliveries' => $user->canAny(Sales::DELIVERY_ACCESS) ? $o->deliveries->map(fn (DeliveryOrder $d) => [
                'id' => $d->id, 'number' => $d->number, 'status' => $d->status, 'date' => $d->delivery_date->toDateString(), 'url' => route('admin.sales.delivery-orders.show', $d),
            ])->values() : [],
            'invoices' => $user->canAny(Sales::INVOICE_ACCESS) ? $o->invoices->map(fn (Invoice $i) => [
                'id' => $i->id, 'number' => $i->number, 'payment_status' => $i->paymentStatus(), 'total' => $i->total, 'currency' => $i->currency, 'url' => route('admin.sales.invoices.show', $i),
            ])->values() : [],
            'actions' => [
                'deliver' => $open && $user->can('pengiriman.kelola'),
                'edit' => $o->status !== 'cancelled' && $user->canAny(['penjualan.kelola', 'pengiriman.kelola']),
                'cancel' => $o->status === 'confirmed' && $user->canAny(['penjualan.kelola', 'penjualan.diskon-bebas']),
            ],
            'urls' => [
                'index' => route('admin.sales.sales-orders.index'), 'deliver' => route('admin.sales.delivery-orders.create', ['order' => $o->id]),
                'update' => route('admin.sales.sales-orders.update', $o), 'cancel' => route('admin.sales.sales-orders.cancel', $o),
            ],
        ]);
    }

    /** Ubah PO, alamat kirim, dan catatan. */
    public function update(Request $request, string $order): RedirectResponse
    {
        $o = SalesOrder::visibleTo($request->user())->findOrFail($order);
        $this->abortUnless($o->status !== 'cancelled' && $request->user()->canAny(['penjualan.kelola', 'pengiriman.kelola']));
        $o->update($request->validate([
            'customer_po_no' => ['nullable', 'string', 'max:255'], 'customer_po_date' => ['nullable', 'date'],
            'delivery_address' => ['nullable', 'string', 'max:2000'], 'notes' => ['nullable', 'string', 'max:2000'],
        ]));

        return back()->with('success', 'Pesanan disimpan.');
    }

    public function cancel(Request $request, string $order): RedirectResponse
    {
        $o = SalesOrder::visibleTo($request->user())->findOrFail($order);
        $this->abortUnless($o->status === 'confirmed' && $request->user()->canAny(['penjualan.kelola', 'penjualan.diskon-bebas']));
        $o->cancel();

        return back()->with('success', 'Pesanan dibatalkan.');
    }
}
