<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Models\Account;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Purchasing\Http\Requests\SupplierPaymentRequest;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Purchasing\Models\SupplierPaymentAllocation;
use App\Domain\Sales\Models\InvoicePayment;
use App\Http\Controllers\Controller;
use App\Support\Biz;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Pembayaran pemasok: diajukan satu orang, disetujui orang lain (pemisahan tugas ada di SupplierPayment::canDecideBy). */
class SupplierPaymentController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/purchasing/supplier-payments/index', [
            'table' => Table::make(SupplierPayment::query()->with('supplier'), $request)
                ->search(['number', 'reference', 'supplier.name'])
                ->sortable(['number', 'paid_on', 'amount'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('supplier_id', fn ($q, $v) => $q->where('supplier_id', $v))
                ->map(fn (SupplierPayment $p) => [
                    'id' => $p->id, 'number' => $p->number, 'supplier' => $p->supplier->name, 'paid_on' => $p->paid_on->toDateString(), 'amount' => $p->amount, 'currency' => $p->currency,
                    'method' => InvoicePayment::METHODS[$p->method] ?? $p->method, 'status' => $p->status, 'url' => route('admin.purchasing.supplier-payments.show', $p),
                ])->get(),
            'filterOptions' => [
                'status' => SupplierPayment::STATUSES,
                'supplier_id' => Supplier::orderBy('name')->get()->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->name])->all(),
            ],
            'urls' => ['create' => $request->user()->can('hutang.kelola') ? route('admin.purchasing.supplier-payments.create') : null],
        ]);
    }

    public function create(): Response
    {
        $bills = SupplierBill::open()->with('supplier')->orderBy('due_date')->get()->groupBy('supplier_id')->map(fn ($rows) => $rows->map(fn (SupplierBill $b) => [
            'value' => (string) $b->id, 'label' => "{$b->number} · faktur {$b->supplier_invoice_no} · sisa ".Money::in($b->outstanding(), $b->currency).' · jatuh tempo '.$b->due_date->format('d/m/Y'), 'outstanding' => $b->outstanding(), 'currency' => $b->currency,
        ])->values()->all());

        return Inertia::render('admin/purchasing/supplier-payments/form', [
            'rates' => Fx::latest(),
            'payment' => ['supplier_id' => '', 'paid_on' => Biz::today()->toDateString(), 'exchange_rate' => '', 'method' => 'transfer', 'account_id' => '', 'reference' => '', 'notes' => '', 'allocations' => [['supplier_bill_id' => '', 'amount' => '']]],
            'suppliers' => Supplier::orderBy('name')->get()->map(fn (Supplier $s) => ['value' => (string) $s->id, 'label' => $s->name])->all(),
            'bills' => $bills,
            'methods' => InvoicePayment::METHODS,
            'accounts' => Account::usable()->where('is_bank', true)->get()->map(fn (Account $a) => ['value' => (string) $a->id, 'label' => $a->label()])->all(),
            'urls' => ['index' => route('admin.purchasing.supplier-payments.index'), 'save' => route('admin.purchasing.supplier-payments.store')],
        ]);
    }

    public function store(SupplierPaymentRequest $request): RedirectResponse
    {
        $payment = DB::transaction(function () use ($request) {
            // Mata uang pembayaran mengikuti tagihannya; kurs = isian atau kurs tanggal bayar. Uang keluar dari bank dalam rupiah pada kurs itu.
            $currency = (string) (SupplierBill::query()->whereKey(array_column($request->validated('allocations'), 'supplier_bill_id'))->value('currency') ?? Fx::BASE);
            $rate = Fx::resolve($currency, CarbonImmutable::parse($request->validated('paid_on')), $request->input('exchange_rate'));
            $payment = SupplierPayment::create([...$request->safe()->except(['allocations', 'exchange_rate']), 'currency' => $currency, 'exchange_rate' => $rate, 'created_by' => $request->user()->id]);
            foreach ($request->validated('allocations') as $allocation) {
                $payment->allocations()->create(['supplier_bill_id' => $allocation['supplier_bill_id'], 'amount' => $allocation['amount']]);
            }

            return $payment;
        });
        $payment->refresh()->notifyApprovers();

        return redirect()->route('admin.purchasing.supplier-payments.show', $payment)->with('success', 'Pembayaran diajukan dan menunggu persetujuan.');
    }

    public function show(Request $request, SupplierPayment $supplierPayment): Response
    {
        $user = $request->user();
        $p = $supplierPayment->load(['supplier', 'creator', 'allocations.bill']);

        return Inertia::render('admin/purchasing/supplier-payments/show', [
            'payment' => [
                'id' => $p->id, 'number' => $p->number, 'status' => $p->status, 'supplier' => $p->supplier->name, 'paid_on' => $p->paid_on->toDateString(),
                'method' => InvoicePayment::METHODS[$p->method] ?? $p->method, 'account' => $p->account_id ? Account::find($p->account_id)?->label() : null, 'reference' => $p->reference,
                'amount' => $p->amount, 'currency' => $p->currency, 'exchange_rate' => $p->exchange_rate, 'amount_base' => $p->toBase($p->amount), 'creator' => $p->creator?->name, 'approved_at' => $p->approved_at?->toDateTimeString(), 'notes' => $p->notes,
                'allocations' => $p->allocations->map(fn (SupplierPaymentAllocation $a) => [
                    'id' => $a->id, 'number' => $a->bill->number, 'supplier_invoice_no' => $a->bill->supplier_invoice_no, 'amount' => $a->amount, 'url' => route('admin.purchasing.supplier-bills.show', $a->bill),
                ])->all(),
            ],
            'abilities' => ['approve' => $p->canDecideBy($user), 'cancel' => $p->status === 'pending' && ($p->created_by === $user->id || $user->can('hutang.setujui'))],
            'urls' => [
                'index' => route('admin.purchasing.supplier-payments.index'), 'approve' => route('admin.purchasing.supplier-payments.approve', $p), 'cancel' => route('admin.purchasing.supplier-payments.cancel', $p),
            ],
        ]);
    }

    public function approve(Request $request, SupplierPayment $supplierPayment): RedirectResponse
    {
        $supplierPayment->approve($request->user());

        return back()->with('success', 'Pembayaran disetujui.');
    }

    public function cancel(Request $request, SupplierPayment $supplierPayment): RedirectResponse
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:255']]);
        $supplierPayment->cancel($request->user(), $data['reason']);

        return back()->with('success', 'Pembayaran dibatalkan.');
    }
}
