<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Http\Requests\SalesOrderRequest;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\DeliveryOrder;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesOrderLine;
use App\Domain\Sales\SalesServiceProvider as Sales;
use App\Domain\Sales\Support\SalesSettings;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Pesanan lazimnya dibuat dari penawaran yang diterima (Penawaran › Diterima pelanggan); pesanan langsung (telepon, PO) menjaga batas diskon sendiri. */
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
            'urls' => ['create' => $request->user()->can('penjualan.kelola') ? route('admin.sales.sales-orders.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $request->user();
        $this->abortUnless($user->can('penjualan.kelola'));
        $customers = Customer::visibleTo($user)->orderBy('name')->get(['id', 'name']);

        return Inertia::render('admin/sales/sales-orders/form', [
            'defaults' => ['order_date' => Biz::today()->toDateString(), 'ppn_rate' => (float) SalesSettings::get('ppn_rate'), 'currency' => Fx::BASE, 'exchange_rate' => ''],
            'currencies' => Fx::options(),
            'rates' => Fx::latest(),
            'options' => [
                'customers' => $customers->map(fn (Customer $c) => ['value' => (string) $c->id, 'label' => $c->name])->values(),
                'items' => $this->itemOptions($user),
            ],
            'rules' => ['discount_sales_max' => (float) SalesSettings::get('discount_sales_max'), 'discount_manager_max' => (float) SalesSettings::get('discount_manager_max')],
            'urls' => ['submit' => route('admin.sales.sales-orders.store'), 'index' => route('admin.sales.sales-orders.index')],
        ]);
    }

    /** Pesanan langsung tanpa penawaran: tidak ada alur persetujuan, jadi diskon di atas batas sales hanya lolos bila pembuatnya boleh menyetujuinya sendiri. */
    public function store(SalesOrderRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $this->guardDiscount($request->user(), $data['lines'], (float) $data['exchange_rate']);

        $order = DB::transaction(function () use ($data, $request) {
            $order = SalesOrder::create([
                ...collect($data)->except('lines')->all(), 'owner_id' => $request->user()->id,
                'delivery_address' => $data['delivery_address'] ?? Customer::findOrFail((int) $data['customer_id'])->address,
            ]);
            foreach ($data['lines'] as $i => $line) {
                $order->lines()->create([...$line, 'discount_pct' => $line['discount_pct'] ?? 0, 'tax_rate' => $line['tax_rate'] ?? 0, 'sort' => $i]);
            }

            return $order->refresh();
        });

        return redirect()->route('admin.sales.sales-orders.show', $order)->with('success', "Pesanan {$order->number} dibuat")
            ->with('warning', SalesOrder::creditProblem($order->customer, $order->toBase($order->total)));
    }

    /**
     * Aturan diskon penawaran (Quotation::levelFor), dengan harga pokok dari data barang.
     *
     * @param  list<array<string, mixed>>  $lines
     */
    private function guardDiscount(User $user, array $lines, float $rate): void
    {
        $lines = collect($lines);
        $costs = Item::whereIn('id', $lines->pluck('item_id')->filter())->pluck('avg_cost', 'id');
        $below = $lines->contains(fn ($l) => ($cost = (float) ($costs[$l['item_id'] ?? 0] ?? 0)) > 0 && (float) $l['unit_price'] * $rate * (1 - (float) ($l['discount_pct'] ?? 0) / 100) < $cost);
        $level = Quotation::levelFor((float) $lines->max(fn ($l) => (float) ($l['discount_pct'] ?? 0)), $below);

        Quotation::selfApprovable($user, $level) || throw ValidationException::withMessages(['lines' => 'Diskon melewati batas sales atau harga di bawah harga pokok. Buat lewat penawaran supaya disetujui orang lain.']);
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
