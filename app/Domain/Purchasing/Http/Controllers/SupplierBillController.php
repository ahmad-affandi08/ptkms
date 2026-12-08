<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Purchasing\Http\Requests\SupplierBillRequest;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\PurchaseReturn;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierBillLine;
use App\Domain\Purchasing\Models\SupplierPaymentAllocation;
use App\Domain\Purchasing\Support\PurchaseSettings;
use App\Domain\Sales\Support\SalesSettings;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\Money;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Tagihan pemasok (faktur pembelian). Pencocokan tiga arah dan penahanan ada di SupplierBill::post. */
class SupplierBillController extends Controller
{
    private const PAYMENT_STATUS = ['draft' => 'Draf', 'hold' => 'Ditahan', 'void' => 'Dibatalkan', 'unpaid' => 'Belum dibayar', 'partial' => 'Dibayar sebagian', 'paid' => 'Lunas', 'overdue' => 'Lewat jatuh tempo'];

    public function index(Request $request): Response
    {
        $manage = $request->user()->can('hutang.kelola');
        // Seperti panel lama, daftar awalnya hanya tagihan yang belum lunas ("Semua" menampilkan yang lunas dan batal juga).
        $request->query->set('filters', ['scope' => 'open', ...(array) $request->query('filters', [])]);

        return Inertia::render('admin/purchasing/supplier-bills/index', [
            'table' => Table::make(SupplierBill::query()->with(['supplier', 'order']), $request)
                ->search(['number', 'supplier_invoice_no', 'supplier.name'])
                ->sortable(['number', 'due_date', 'total'])
                ->defaultSort('id', 'desc')
                ->filter('scope', fn ($q, $v) => match ($v) {
                    'open' => $q->whereIn('status', ['draft', 'open', 'hold'])->where(fn ($w) => $w->where('status', 'draft')->orWhereColumn('paid_total', '<', 'total')),
                    'overdue' => $q->where('status', 'open')->whereColumn('paid_total', '<', 'total')->whereDate('due_date', '<', Biz::today()),
                    'hold' => $q->where('status', 'hold'),
                    default => $q,
                })
                ->filter('supplier_id', fn ($q, $v) => $q->where('supplier_id', $v))
                ->map(fn (SupplierBill $b) => [
                    'id' => $b->id, 'number' => $b->number, 'supplier_invoice_no' => $b->supplier_invoice_no, 'supplier' => $b->supplier->name, 'due_date' => $b->due_date->toDateString(),
                    'total' => $b->total, 'currency' => $b->currency, 'outstanding' => $b->outstanding(), 'status' => $b->paymentStatus(), 'url' => route('admin.purchasing.supplier-bills.show', $b),
                    'edit_url' => $manage && $b->status === 'draft' ? route('admin.purchasing.supplier-bills.edit', $b) : null,
                ])->get(),
            'filterOptions' => [
                'scope' => ['open' => 'Belum lunas', 'overdue' => 'Lewat jatuh tempo', 'hold' => 'Ditahan', 'all' => 'Semua'],
                'supplier_id' => Supplier::orderBy('name')->get()->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->name])->all(),
            ],
            'status_labels' => self::PAYMENT_STATUS,
            'urls' => ['create' => $manage ? route('admin.purchasing.supplier-bills.create') : null],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new SupplierBill(['bill_date' => Biz::today()]), [
            ['purchase_order_line_id' => null, 'account_id' => '', 'description' => '', 'qty' => 1, 'unit' => 'unit', 'unit_price' => '', 'discount_pct' => 0, 'tax_rate' => (float) SalesSettings::get('ppn_rate')],
        ]);
    }

    public function store(SupplierBillRequest $request): RedirectResponse
    {
        $bill = DB::transaction(function () use ($request) {
            $bill = SupplierBill::create([...$request->headerData(), 'created_by' => $request->user()->id]);
            $this->saveLines($bill, $request->lines());

            return $bill;
        });

        return redirect()->route('admin.purchasing.supplier-bills.show', $bill)->with('success', 'Tagihan disimpan sebagai draf.');
    }

    public function show(Request $request, SupplierBill $supplierBill): Response
    {
        $user = $request->user();
        $b = $supplierBill->load(['supplier', 'order', 'lines', 'allocations.payment', 'returns']);
        $manage = $user->can('hutang.kelola');
        $open = in_array($b->status, ['open', 'hold'], true);

        return Inertia::render('admin/purchasing/supplier-bills/show', [
            'bill' => [
                'id' => $b->id, 'number' => $b->number, 'status' => $b->paymentStatus(), 'raw_status' => $b->status, 'supplier' => $b->supplier->name, 'supplier_invoice_no' => $b->supplier_invoice_no,
                'tax_invoice_no' => $b->tax_invoice_no, 'purchase_order' => $b->order ? ['number' => $b->order->number, 'url' => route('admin.purchasing.purchase-orders.show', $b->order)] : null,
                'bill_date' => $b->bill_date->toDateString(), 'due_date' => $b->due_date->toDateString(), 'hold_reason' => $b->hold_reason, 'void_reason' => $b->void_reason, 'variance' => $b->variance,
                'notes' => $b->notes, 'currency' => $b->currency, 'exchange_rate' => $b->exchange_rate, 'subtotal' => $b->subtotal, 'discount_total' => $b->discount_total, 'tax_total' => $b->tax_total, 'total' => $b->total, 'paid_total' => $b->paid_total, 'outstanding' => $b->outstanding(),
                'lines' => $b->lines->map(fn (SupplierBillLine $l) => [
                    'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'line_total' => $l->line_total,
                ])->all(),
                'returns' => $b->returns->map(fn ($r) => ['id' => $r->id, 'number' => $r->number, 'date' => $r->return_date->toDateString(), 'total' => $r->total, 'url' => route('admin.purchasing.purchase-returns.show', $r)])->all(),
                'payments' => $b->allocations->map(fn (SupplierPaymentAllocation $a) => [
                    'id' => $a->id, 'number' => $a->payment->number, 'status' => $a->payment->status, 'amount' => $a->amount, 'url' => route('admin.purchasing.supplier-payments.show', $a->payment),
                ])->all(),
            ],
            'abilities' => [
                'edit' => $manage && $b->status === 'draft', 'post' => $manage && $b->status === 'draft', 'delete' => $manage && $b->status === 'draft', 'release' => $b->canReleaseBy($user),
                'return' => $manage && $open, 'use_credit' => $manage && $open && $b->outstanding() > 0 && PurchaseReturn::supplierCredit($b->supplier_id, $b->currency) > 0, 'tax_number' => $manage && $open, 'void' => $manage && $open && $b->paid_total <= 0,
            ],
            'credit_available' => PurchaseReturn::supplierCredit($b->supplier_id, $b->currency),
            'tolerance_pct' => (float) PurchaseSettings::get('bill_tolerance_pct'),
            'urls' => [
                'return' => route('admin.purchasing.purchase-returns.create', ['bill' => $b->id]), 'use_credit' => route('admin.purchasing.supplier-bills.use-credit', $b), 'index' => route('admin.purchasing.supplier-bills.index'), 'edit' => route('admin.purchasing.supplier-bills.edit', $b), 'post' => route('admin.purchasing.supplier-bills.post', $b),
                'destroy' => route('admin.purchasing.supplier-bills.destroy', $b), 'release' => route('admin.purchasing.supplier-bills.release', $b),
                'tax_number' => route('admin.purchasing.supplier-bills.tax-number', $b), 'void' => route('admin.purchasing.supplier-bills.void', $b),
            ],
        ]);
    }

    public function edit(SupplierBill $supplierBill): Response|RedirectResponse
    {
        if ($supplierBill->status !== 'draft') {
            return redirect()->route('admin.purchasing.supplier-bills.show', $supplierBill);
        }

        return $this->form($supplierBill->load('order'), $supplierBill->lines->map(fn (SupplierBillLine $l) => [
            'purchase_order_line_id' => $l->purchase_order_line_id, 'account_id' => $l->account_id ? (string) $l->account_id : '', 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit,
            'unit_price' => $l->unit_price, 'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate,
        ])->values()->all());
    }

    public function update(SupplierBillRequest $request, SupplierBill $supplierBill): RedirectResponse
    {
        $supplierBill->status === 'draft' || throw new DomainException('Tagihan yang sudah diposting tidak bisa diubah.');
        DB::transaction(function () use ($request, $supplierBill) {
            $supplierBill->update($request->headerData());
            $this->saveLines($supplierBill, $request->lines());
        });

        return redirect()->route('admin.purchasing.supplier-bills.show', $supplierBill)->with('success', 'Tagihan disimpan.');
    }

    public function destroy(SupplierBill $supplierBill): RedirectResponse
    {
        $supplierBill->status === 'draft' || throw new DomainException('Hanya draf tagihan yang bisa dihapus.');
        $supplierBill->delete();

        return redirect()->route('admin.purchasing.supplier-bills.index')->with('success', 'Draf tagihan dihapus.');
    }

    public function post(Request $request, SupplierBill $supplierBill): RedirectResponse
    {
        $supplierBill->post($request->user());

        return redirect()->route('admin.purchasing.supplier-bills.show', $supplierBill)->with('success', 'Tagihan diposting.');
    }

    public function release(Request $request, SupplierBill $supplierBill): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $supplierBill->release($request->user(), $data['note']);

        return back()->with('success', 'Tagihan dilepas dan siap dibayar.');
    }

    public function taxNumber(Request $request, SupplierBill $supplierBill): RedirectResponse
    {
        $data = $request->validate(['tax_invoice_no' => ['nullable', 'string', 'max:255']]);
        in_array($supplierBill->status, ['open', 'hold'], true) || throw new DomainException('Nomor faktur pajak hanya bisa diubah pada tagihan yang sudah diposting.');
        $supplierBill->update($data);

        return back()->with('success', 'Nomor faktur pajak disimpan.');
    }

    public function void(Request $request, SupplierBill $supplierBill): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $supplierBill->void($data['reason']);

        return back()->with('success', 'Tagihan dibatalkan.');
    }

    /** Pakai piutang ke pemasok (dari retur) untuk mengurangi tagihan ini. */
    public function useCredit(Request $request, SupplierBill $supplierBill): RedirectResponse
    {
        $data = $request->validate(['amount' => ['required', 'numeric', 'min:0.01'], 'used_on' => ['required', 'date']]);
        $used = PurchaseReturn::useCredit($supplierBill, (float) $data['amount'], CarbonImmutable::parse($data['used_on']), $request->user());

        return back()->with('success', 'Piutang ke pemasok dipakai '.Money::in($used, $supplierBill->currency).'.');
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function saveLines(SupplierBill $bill, array $lines): void
    {
        $bill->lines()->delete();
        foreach ($lines as $sort => $line) {
            $bill->lines()->create([...$line, 'sort' => $sort]);
        }
    }

    /** @param  array<int, array<string, mixed>>  $lines */
    private function form(SupplierBill $bill, array $lines): Response
    {
        $order = $bill->purchase_order_id ? $bill->order : null;

        return Inertia::render('admin/purchasing/supplier-bills/form', [
            'bill' => [
                'id' => $bill->id, 'number' => $bill->number, 'supplier_id' => $bill->supplier_id ? (string) $bill->supplier_id : '', 'supplier_invoice_no' => $bill->supplier_invoice_no ?? '',
                'tax_invoice_no' => $bill->tax_invoice_no ?? '', 'bill_date' => $bill->bill_date->toDateString(), 'due_date' => $bill->exists ? $bill->due_date->toDateString() : '', 'notes' => $bill->notes ?? '',
                'purchase_order' => $order instanceof PurchaseOrder ? ['number' => $order->number, 'url' => route('admin.purchasing.purchase-orders.show', $order)] : null, 'lines' => $lines,
                'currency' => $bill->currency ?: Fx::BASE, 'exchange_rate' => $bill->exists && $bill->currency !== Fx::BASE ? (float) $bill->exchange_rate : '',
            ],
            'currencies' => Fx::options(),
            'rates' => Fx::latest(),
            'suppliers' => Supplier::where('is_active', true)->orWhere('id', $bill->supplier_id)->orderBy('name')->get()->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->name])->all(),
            'accounts' => Account::usable()->whereIn('type', ['expense', 'cogs', 'asset'])->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            'tolerance_pct' => (float) PurchaseSettings::get('bill_tolerance_pct'),
            'ppn_rate' => (float) SalesSettings::get('ppn_rate'),
            'urls' => [
                'index' => route('admin.purchasing.supplier-bills.index'),
                'save' => $bill->exists ? route('admin.purchasing.supplier-bills.update', $bill) : route('admin.purchasing.supplier-bills.store'),
                'post' => $bill->exists ? route('admin.purchasing.supplier-bills.post', $bill) : null,
                'destroy' => $bill->exists ? route('admin.purchasing.supplier-bills.destroy', $bill) : null,
            ],
        ]);
    }
}
