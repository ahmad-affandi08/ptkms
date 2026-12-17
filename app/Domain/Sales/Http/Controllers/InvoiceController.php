<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Invoice;
use App\Domain\Sales\Models\InvoiceLine;
use App\Domain\Sales\Models\InvoicePayment;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Models\SalesReturn;
use App\Domain\Sales\Support\SalesSettings;
use App\Support\Biz;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Faktur dibuat dari surat jalan yang sudah terkirim (Surat Jalan › Buat faktur). */
class InvoiceController extends SalesController
{
    private const PAYMENT_STATUSES = ['unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Lewat jatuh tempo', 'void' => 'Dibatalkan'];

    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->defaultFilter($request, 'view', 'open');

        return Inertia::render('admin/sales/invoices/index', [
            'table' => Table::make(Invoice::visibleTo($user)->with('customer'), $request)
                ->search(['number', 'customer.name'])
                ->sortable(['invoice_date', 'due_date', 'total', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('view', fn ($q, $v) => match ($v) {
                    'open' => $q->open(), 'overdue' => $q->open()->whereDate('due_date', '<', Biz::today()), default => $q,
                })
                ->filter('customer_id', fn ($q, $v) => $q->where('customer_id', $v))
                ->map(fn (Invoice $i) => [
                    'id' => $i->id, 'number' => $i->number, 'customer' => $i->customer->name, 'invoice_date' => $i->invoice_date->toDateString(), 'due_date' => $i->due_date->toDateString(),
                    'total' => $i->total, 'currency' => $i->currency, 'outstanding' => $i->outstanding(), 'payment_status' => $i->paymentStatus(), 'url' => route('admin.sales.invoices.show', $i),
                    'pdf_url' => route('documents.pdf', ['type' => 'invoice', 'id' => $i->id]),
                ]),
            'filterOptions' => [
                'view' => ['open' => 'Belum lunas', 'overdue' => 'Lewat jatuh tempo', 'all' => 'Semua'],
                'customer_id' => Customer::whereHas('invoices', fn ($q) => $q->visibleTo($user))->orderBy('name')->pluck('name', 'id')->all(),
            ],
            'paymentStatuses' => self::PAYMENT_STATUSES,
        ]);
    }

    public function show(Request $request, string $invoice): Response
    {
        $user = $request->user();
        $i = Invoice::visibleTo($user)->with(['customer', 'order', 'delivery', 'lines', 'payments', 'returns'])->findOrFail($invoice);
        $manage = $user->can('faktur.kelola');
        $issued = $i->status === 'issued';

        return Inertia::render('admin/sales/invoices/show', [
            'invoice' => [
                'id' => $i->id, 'number' => $i->number, 'status' => $i->status, 'payment_status' => $i->paymentStatus(), 'customer' => $i->customer->name,
                'invoice_date' => $i->invoice_date->toDateString(), 'due_date' => $i->due_date->toDateString(), 'tax_invoice_no' => $i->tax_invoice_no, 'notes' => $i->notes, 'void_reason' => $i->void_reason,
                'order' => $i->order ? ['number' => $i->order->number, 'url' => SalesOrder::visibleTo($user)->whereKey($i->sales_order_id)->exists() ? route('admin.sales.sales-orders.show', $i->order) : null] : null,
                'delivery' => $i->delivery?->number,
                'currency' => $i->currency, 'exchange_rate' => $i->exchange_rate, 'subtotal' => $i->subtotal, 'discount_total' => $i->discount_total, 'tax_total' => $i->tax_total, 'total' => $i->total, 'paid_total' => $i->paid_total, 'outstanding' => $i->outstanding(),
            ],
            'lines' => $i->lines->map(fn (InvoiceLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct,
                'tax_rate' => $l->tax_rate, 'line_total' => $l->line_total,
            ])->values(),
            'payments' => $i->payments->map(fn (InvoicePayment $p) => ['id' => $p->id, 'paid_on' => $p->paid_on->toDateString(), 'amount' => $p->amount, 'method' => $p->method, 'reference' => $p->reference, 'receipt_url' => in_array($p->method, ['credit', 'credit_use'], true) ? null : route('documents.pdf', ['type' => 'receipt', 'id' => $p->id])])->values(),
            'methods' => InvoicePayment::METHODS + ['credit' => 'Nota kredit (retur)', 'credit_use' => 'Pemakaian saldo kredit'],
            'rates' => Fx::latest(),
            'returns' => $i->returns->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'total' => $r->total, 'url' => route('admin.sales.sales-returns.show', $r)])->values(),
            'accounts' => $manage ? Account::usable()->where('is_bank', true)->get()->mapWithKeys(fn (Account $a) => [$a->id => $a->label()])->all() : [],
            'credit_available' => SalesReturn::customerCredit($i->customer_id, $i->currency),
            'actions' => ['use_credit' => $issued && $manage && $i->outstanding() > 0 && SalesReturn::customerCredit($i->customer_id, $i->currency) > 0, 'return' => $issued && $manage, 'tax_no' => $issued && $manage, 'take_tax_no' => $issued && $manage && $i->tax_total > 0 && blank($i->tax_invoice_no) && SalesSettings::taxSerial() !== null, 'void' => $issued && $i->paid_total <= 0 && $manage, 'pay' => $issued && $manage && $i->outstanding() > 0],
            'urls' => [
                'index' => route('admin.sales.invoices.index'), 'pdf' => route('documents.pdf', ['type' => 'invoice', 'id' => $i->id]),
                'use_credit' => route('admin.sales.invoices.use-credit', $i), 'return' => route('admin.sales.sales-returns.create', ['invoice' => $i->id]), 'update' => route('admin.sales.invoices.update', $i), 'void' => route('admin.sales.invoices.void', $i), 'take_tax_no' => route('admin.sales.invoices.tax-number', $i), 'pay' => route('admin.sales.invoices.payments.store', $i),
            ],
        ]);
    }

    /** No. faktur pajak (diisi manual dari e-Faktur/Coretax) dan catatan di faktur. */
    public function update(Request $request, string $invoice): RedirectResponse
    {
        $i = Invoice::visibleTo($request->user())->findOrFail($invoice);
        $this->abortUnless($i->status === 'issued' && $request->user()->can('faktur.kelola'));
        $i->update($request->validate(['tax_invoice_no' => ['nullable', 'string', 'max:255', Rule::unique('invoices', 'tax_invoice_no')->ignore($i->id)], 'notes' => ['nullable', 'string', 'max:2000']]));

        return back()->with('success', 'Faktur disimpan.');
    }

    public function takeTaxNumber(Request $request, string $invoice): RedirectResponse
    {
        $i = Invoice::visibleTo($request->user())->findOrFail($invoice);
        $this->abortUnless($request->user()->can('faktur.kelola'));

        return back()->with('success', 'Nomor faktur pajak '.$i->assignTaxNumber().' dipakai.');
    }

    public function void(Request $request, string $invoice): RedirectResponse
    {
        $i = Invoice::visibleTo($request->user())->findOrFail($invoice);
        $this->abortUnless($i->status === 'issued' && $request->user()->can('faktur.kelola'));
        $i->void($request->validate(['reason' => ['required', 'string', 'max:255']])['reason']);

        return back()->with('success', 'Faktur dibatalkan.');
    }

    /** Pakai saldo kredit pelanggan (dari retur) untuk membayar faktur ini. */
    public function useCredit(Request $request, string $invoice): RedirectResponse
    {
        $i = Invoice::visibleTo($request->user())->findOrFail($invoice);
        $this->abortUnless($request->user()->can('faktur.kelola'));
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'used_on' => ['required', 'date']]);
        $used = SalesReturn::useCredit($i, (float) $data['amount'], Carbon::parse($data['used_on']), $request->user());

        return back()->with('success', 'Saldo kredit dipakai '.Money::in($used, $i->currency).'.');
    }

    public function pay(Request $request, string $invoice): RedirectResponse
    {
        $i = Invoice::visibleTo($request->user())->findOrFail($invoice);
        $this->abortUnless($request->user()->can('faktur.kelola'));
        $data = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01'],
            'paid_on' => ['required', 'date', 'before_or_equal:'.Biz::today()->toDateString()],
            'method' => ['required', Rule::in(array_keys(InvoicePayment::METHODS))],
            'account_id' => ['nullable', Rule::exists('accounts', 'id')->where('is_bank', true)->where('is_active', true)],
            'reference' => ['nullable', 'string', 'max:255'],
            'exchange_rate' => ['nullable', 'numeric', 'gt:0', 'max:999999999'],
        ]);
        $i->recordPayment((float) $data['amount'], Carbon::parse($data['paid_on']), $data['method'], $data['reference'] ?? null, $request->user(), isset($data['account_id']) ? (int) $data['account_id'] : null, isset($data['exchange_rate']) ? (float) $data['exchange_rate'] : null);

        return back()->with('success', 'Pembayaran dicatat');
    }
}
