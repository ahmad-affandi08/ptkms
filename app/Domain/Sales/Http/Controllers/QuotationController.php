<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Accounting\Support\Fx;
use App\Domain\Inventory\Models\Item;
use App\Domain\Sales\Http\Requests\QuotationRequest;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\CustomerContact;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Domain\Sales\Models\QuotationLine;
use App\Domain\Sales\Models\SalesOrder;
use App\Domain\Sales\Support\SalesSettings;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/quotations/index', [
            'table' => Table::make(Quotation::visibleTo($user)->with(['customer', 'owner']), $request)
                ->search(['number', 'subject', 'customer.name'])
                ->sortable(['number', 'total', 'quote_date', 'valid_until', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->map(fn (Quotation $q) => [
                    'id' => $q->id, 'number' => $q->number, 'subject' => $q->subject, 'note' => $q->status === 'draft' ? $q->approval_note : null,
                    'customer' => $q->customer->name, 'total' => $q->total, 'currency' => $q->currency, 'status' => $q->status, 'valid_until' => $q->valid_until->toDateString(), 'owner' => $q->owner?->name,
                    'url' => route('admin.sales.quotations.show', $q),
                    'edit_url' => $q->editableBy($user) ? route('admin.sales.quotations.edit', $q) : null,
                    'pdf_url' => route('documents.pdf', ['type' => 'quotation', 'id' => $q->id]),
                ]),
            'filterOptions' => ['status' => Quotation::STATUSES],
            'urls' => ['create' => $user->can('penjualan.kelola') ? route('admin.sales.quotations.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->abortUnless($request->user()->can('penjualan.kelola'));

        return $this->form($request, null);
    }

    public function store(QuotationRequest $request): RedirectResponse
    {
        $quotation = DB::transaction(function () use ($request) {
            $data = $request->validated();
            $quotation = Quotation::create([...collect($data)->except('lines')->all(), 'owner_id' => $request->user()->id]);
            $this->syncLines($quotation, $data['lines']);

            return $quotation;
        });

        return redirect()->route('admin.sales.quotations.show', $quotation)->with('success', 'Penawaran dibuat.');
    }

    public function show(Request $request, string $quotation): Response
    {
        $user = $request->user();
        $q = $this->find($request, $quotation)->load(['customer', 'contact', 'opportunity', 'owner', 'approver', 'lines']);
        $showCost = $user->can('harga-beli.lihat');
        $manage = $q->manageableBy($user);
        $decide = $q->canDecideBy($user);
        $net = $q->toBase((float) $q->subtotal - (float) $q->discount_total); // rupiah, sebanding dengan harga pokok
        $cost = (float) $q->lines->sum(fn (QuotationLine $l) => $l->qty * $l->cost);

        return Inertia::render('admin/sales/quotations/show', [
            'quotation' => [
                'id' => $q->id, 'number' => $q->number, 'subject' => $q->subject, 'status' => $q->status, 'approval_level' => $q->approval_level, 'approval_note' => $q->approval_note,
                'quote_date' => $q->quote_date->toDateString(), 'valid_until' => $q->valid_until->toDateString(),
                'customer' => ['name' => $q->customer->name, 'url' => route('admin.sales.customers.show', $q->customer)],
                'contact' => $q->contact?->name, 'opportunity' => $q->opportunity ? ['title' => $q->opportunity->title, 'url' => route('admin.sales.opportunities.show', $q->opportunity)] : null,
                'owner' => $q->owner?->name, 'approver' => $q->approver?->name, 'approved_at' => $q->approved_at?->toDateTimeString(),
                'terms' => $q->terms, 'notes' => $q->notes,
                'subtotal' => $q->subtotal, 'discount_total' => $q->discount_total, 'tax_total' => $q->tax_total, 'total' => $q->total, 'currency' => $q->currency, 'exchange_rate' => $q->exchange_rate,
                'max_discount' => $q->maxDiscount(), 'required_level' => $q->requiredLevel(),
                'margin' => $showCost && $cost > 0 && $net > 0 ? ['pct' => round(($net - $cost) / $net * 100, 1), 'cost' => $cost] : null,
            ],
            'lines' => $q->lines->map(fn (QuotationLine $l) => [
                'id' => $l->id, 'description' => $l->description, 'qty' => $l->qty, 'unit' => $l->unit, 'unit_price' => $l->unit_price,
                'discount_pct' => $l->discount_pct, 'tax_rate' => $l->tax_rate, 'line_total' => $l->line_total,
            ])->values(),
            'actions' => [
                'edit' => $q->editableBy($user), 'submit' => $q->status === 'draft' && $manage, 'decide' => $decide,
                'sent' => $q->status === 'approved' && $manage, 'answer' => in_array($q->status, ['approved', 'sent'], true) && $manage,
                'duplicate' => $user->can('penjualan.kelola'), 'cancel' => in_array($q->status, ['draft', 'pending_approval', 'approved', 'sent'], true) && $manage,
            ],
            'urls' => [
                'index' => route('admin.sales.quotations.index'), 'edit' => route('admin.sales.quotations.edit', $q),
                'pdf' => route('documents.pdf', ['type' => 'quotation', 'id' => $q->id]),
                ...collect(['submit', 'approve', 'send-back', 'sent', 'accept', 'decline', 'duplicate', 'cancel'])->mapWithKeys(fn ($a) => [str_replace('-', '_', $a) => route("admin.sales.quotations.$a", $q)])->all(),
            ],
        ]);
    }

    public function edit(Request $request, string $quotation): Response
    {
        $q = $this->find($request, $quotation);
        $this->abortUnless($q->editableBy($request->user()));

        return $this->form($request, $q->load('lines'));
    }

    public function update(QuotationRequest $request, string $quotation): RedirectResponse
    {
        $q = $this->find($request, $quotation);
        $this->abortUnless($q->editableBy($request->user()));

        DB::transaction(function () use ($request, $q) {
            $data = $request->validated();
            $q->update(collect($data)->except('lines')->all());
            $q->lines()->delete();
            $this->syncLines($q, $data['lines']);
        });

        return redirect()->route('admin.sales.quotations.show', $q)->with('success', 'Penawaran disimpan.');
    }

    public function submit(Request $request, string $quotation): RedirectResponse
    {
        $q = $this->manageable($request, $quotation);
        $q->submit($request->user());

        return back()->with('success', 'Penawaran diajukan');
    }

    public function approve(Request $request, string $quotation): RedirectResponse
    {
        $data = $request->validate(['note' => ['nullable', 'string', 'max:255']]);
        $this->find($request, $quotation)->approve($request->user(), $data['note'] ?? null);

        return back()->with('success', 'Penawaran disetujui');
    }

    public function sendBack(Request $request, string $quotation): RedirectResponse
    {
        $data = $request->validate(['note' => ['required', 'string', 'max:255']]);
        $this->find($request, $quotation)->sendBack($request->user(), $data['note']);

        return back()->with('success', 'Dikembalikan ke sales');
    }

    public function sent(Request $request, string $quotation): RedirectResponse
    {
        $this->manageable($request, $quotation)->markSent();

        return back()->with('success', 'Penawaran ditandai terkirim');
    }

    /** Diterima pelanggan; bila diminta langsung dibuatkan pesanan, dengan peringatan bila batas kredit terlampaui. */
    public function accept(Request $request, string $quotation): RedirectResponse
    {
        $q = $this->manageable($request, $quotation);
        $data = $request->validate(['make_order' => ['boolean'], 'po_no' => ['nullable', 'string', 'max:255'], 'po_date' => ['nullable', 'date']]);

        $q->accept();
        if (! ($data['make_order'] ?? false)) {
            return back()->with('success', 'Penawaran diterima');
        }

        $order = $q->toOrder($request->user(), $data['po_no'] ?? null, isset($data['po_date']) ? Carbon::parse($data['po_date']) : null);
        $problem = SalesOrder::creditProblem($q->customer, $order->toBase($order->total));

        return redirect()->route('admin.sales.sales-orders.show', $order)->with('success', "Pesanan {$order->number} dibuat")->with('warning', $problem);
    }

    public function decline(Request $request, string $quotation): RedirectResponse
    {
        $data = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        $this->manageable($request, $quotation)->decline($data['reason'] ?? null);

        return back()->with('success', 'Dicatat ditolak');
    }

    public function duplicate(Request $request, string $quotation): RedirectResponse
    {
        $q = $this->find($request, $quotation);
        $this->abortUnless($request->user()->can('penjualan.kelola'));

        return redirect()->route('admin.sales.quotations.edit', $q->duplicate($request->user()))->with('success', 'Salinan dibuat sebagai draf.');
    }

    public function cancel(Request $request, string $quotation): RedirectResponse
    {
        $this->manageable($request, $quotation)->cancel();

        return back()->with('success', 'Penawaran dibatalkan');
    }

    private function find(Request $request, string $id): Quotation
    {
        return Quotation::visibleTo($request->user())->findOrFail($id);
    }

    private function manageable(Request $request, string $id): Quotation
    {
        $q = $this->find($request, $id);
        $this->abortUnless($q->manageableBy($request->user()));

        return $q;
    }

    /** @param  list<array<string, mixed>>  $lines */
    private function syncLines(Quotation $quotation, array $lines): void
    {
        foreach ($lines as $i => $line) {
            $quotation->lines()->create([...$line, 'discount_pct' => $line['discount_pct'] ?? 0, 'tax_rate' => $line['tax_rate'] ?? 0, 'sort' => $i]);
        }
    }

    private function form(Request $request, ?Quotation $quotation): Response
    {
        $user = $request->user();
        $customers = Customer::visibleTo($user)->orderBy('name')->get(['id', 'name']);
        $ids = $customers->pluck('id');
        $ppn = (float) SalesSettings::get('ppn_rate');
        $showCost = $user->can('harga-beli.lihat');

        return Inertia::render('admin/sales/quotations/form', [
            'quotation' => $quotation ? [
                ...$quotation->only(['customer_id', 'contact_id', 'subject', 'opportunity_id', 'terms', 'notes', 'currency']), 'exchange_rate' => $quotation->isForeign() ? $quotation->exchange_rate : '',
                'quote_date' => $quotation->quote_date->toDateString(), 'valid_until' => $quotation->valid_until->toDateString(),
                'lines' => $quotation->lines->map(fn (QuotationLine $l) => $l->only(['item_id', 'description', 'qty', 'unit', 'unit_price', 'discount_pct', 'tax_rate']))->values(),
            ] : null,
            'defaults' => [
                'customer_id' => $request->integer('customer_id') ?: '', 'subject' => Str::limit($request->string('subject')->toString(), 255, ''), 'opportunity_id' => $request->integer('opportunity_id') ?: '',
                'quote_date' => Biz::today()->toDateString(), 'valid_until' => Biz::today()->addDays((int) SalesSettings::get('quote_valid_days'))->toDateString(),
                'terms' => SalesSettings::get('terms'), 'ppn_rate' => $ppn, 'currency' => Fx::BASE, 'exchange_rate' => '',
            ],
            'currencies' => Fx::options(),
            'rates' => Fx::latest(),
            'options' => [
                'customers' => $customers->map(fn (Customer $c) => ['value' => (string) $c->id, 'label' => $c->name])->values(),
                'contacts' => CustomerContact::whereIn('customer_id', $ids)->orderBy('name')->get()->groupBy('customer_id')->map(fn ($g) => $g->map(fn (CustomerContact $c) => ['value' => (string) $c->id, 'label' => $c->name])->values()),
                'opportunities' => Opportunity::visibleTo($user)->whereIn('customer_id', $ids)->where(fn ($q) => $q->whereNotIn('stage', ['won', 'lost'])->when($quotation?->opportunity_id, fn ($w) => $w->orWhere('id', $quotation?->opportunity_id)))
                    ->orderBy('title')->get()->groupBy('customer_id')->map(fn ($g) => $g->map(fn (Opportunity $o) => ['value' => (string) $o->id, 'label' => $o->title])->values()),
                'items' => Item::where('is_active', true)->with('brand')->orderBy('name')->get()->map(fn (Item $i) => [
                    'value' => (string) $i->id, 'label' => $i->name, 'description' => trim(implode(' ', array_filter([$i->name, $i->brand?->name, $i->model]))), 'unit' => $i->unit,
                    'price' => $i->sell_price, 'tax_rate' => $i->tax_exempt ? 0 : $ppn, 'cost' => $showCost ? $i->avg_cost : null,
                ])->values(),
            ],
            'rules' => ['discount_sales_max' => (float) SalesSettings::get('discount_sales_max'), 'discount_manager_max' => (float) SalesSettings::get('discount_manager_max')],
            'urls' => [
                'submit' => $quotation ? route('admin.sales.quotations.update', $quotation) : route('admin.sales.quotations.store'),
                'index' => route('admin.sales.quotations.index'),
                'show' => $quotation ? route('admin.sales.quotations.show', $quotation) : null,
            ],
        ]);
    }
}
