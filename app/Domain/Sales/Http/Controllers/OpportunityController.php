<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Sales\Http\Requests\OpportunityRequest;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Opportunity;
use App\Domain\Sales\Models\Quotation;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class OpportunityController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $this->defaultFilter($request, 'open', 'open');

        return Inertia::render('admin/sales/opportunities/index', [
            'table' => Table::make(Opportunity::visibleTo($user)->with(['customer', 'owner']), $request)
                ->search(['title', 'customer.name'])
                ->sortable(['amount', 'expected_close', 'id'])
                ->defaultSort('id', 'desc')
                ->filter('stage', fn ($q, $v) => $q->where('stage', $v))
                ->filter('open', fn ($q, $v) => match ($v) {
                    'open' => $q->whereNotIn('stage', ['won', 'lost']), 'closed' => $q->whereIn('stage', ['won', 'lost']), default => $q,
                })
                ->map(fn (Opportunity $o) => [
                    'id' => $o->id, 'title' => $o->title, 'customer' => $o->customer->name, 'stage' => $o->stage, 'amount' => $o->amount,
                    'expected_close' => $o->expected_close?->toDateString(), 'overdue' => $o->isOpen() && $o->expected_close?->lt(Biz::today()), 'owner' => $o->owner?->name,
                    'url' => route('admin.sales.opportunities.show', $o), ...$this->links($o, $request),
                ]),
            'filterOptions' => ['stage' => Opportunity::STAGES, 'open' => ['open' => 'Masih berjalan', 'closed' => 'Selesai (menang/kalah)', 'all' => 'Semua']],
            'stages' => Opportunity::STAGES,
            'urls' => ['create' => $user->can('penjualan.kelola') ? route('admin.sales.opportunities.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->abortUnless($request->user()->can('penjualan.kelola'));

        return $this->form($request, null);
    }

    public function store(OpportunityRequest $request): RedirectResponse
    {
        $opportunity = Opportunity::create([...$request->validated(), 'amount' => $request->validated('amount') ?? 0, 'owner_id' => $request->user()->id]);

        return redirect()->route('admin.sales.opportunities.show', $opportunity)->with('success', 'Prospek ditambahkan.');
    }

    public function show(Request $request, string $opportunity): Response
    {
        $user = $request->user();
        $opportunity = Opportunity::visibleTo($user)->with(['customer', 'owner'])->findOrFail($opportunity);

        return Inertia::render('admin/sales/opportunities/show', [
            'opportunity' => [
                'id' => $opportunity->id, 'title' => $opportunity->title, 'stage' => $opportunity->stage, 'amount' => $opportunity->amount,
                'expected_close' => $opportunity->expected_close?->toDateString(), 'source' => Opportunity::SOURCES[$opportunity->source] ?? $opportunity->source,
                'lost_reason' => $opportunity->lost_reason, 'owner' => $opportunity->owner?->name, 'open' => $opportunity->isOpen(),
                'customer' => ['name' => $opportunity->customer->name, 'url' => Customer::visibleTo($user)->whereKey($opportunity->customer_id)->exists() ? route('admin.sales.customers.show', $opportunity->customer_id) : null],
            ],
            'quotations' => $opportunity->quotations()->visibleTo($user)->latest('id')->get()->map(fn (Quotation $q) => [
                'id' => $q->id, 'number' => $q->number, 'status' => $q->status, 'total' => $q->total, 'url' => route('admin.sales.quotations.show', $q),
            ])->values(),
            'stages' => Opportunity::STAGES,
            'urls' => ['index' => route('admin.sales.opportunities.index'), ...$this->links($opportunity, $request)],
        ]);
    }

    public function edit(Request $request, string $opportunity): Response
    {
        $opportunity = Opportunity::visibleTo($request->user())->findOrFail($opportunity);
        $this->abortUnless($opportunity->editableBy($request->user()));

        return $this->form($request, $opportunity);
    }

    public function update(OpportunityRequest $request, string $opportunity): RedirectResponse
    {
        $opportunity = Opportunity::visibleTo($request->user())->findOrFail($opportunity);
        $this->abortUnless($opportunity->editableBy($request->user()));
        $opportunity->update([...$request->validated(), 'amount' => $request->validated('amount') ?? 0]);

        return redirect()->route('admin.sales.opportunities.show', $opportunity)->with('success', 'Prospek disimpan.');
    }

    public function stage(Request $request, string $opportunity): RedirectResponse
    {
        $opportunity = Opportunity::visibleTo($request->user())->findOrFail($opportunity);
        $this->abortUnless($opportunity->isOpen() && $opportunity->editableBy($request->user()));
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys(array_diff_key(Opportunity::STAGES, [$opportunity->stage => 1])))],
            'lost_reason' => [Rule::requiredIf($request->input('stage') === 'lost'), 'nullable', 'string', 'max:255'],
        ]);
        $opportunity->moveTo($data['stage'], $data['lost_reason'] ?? null);

        return back()->with('success', 'Tahap diperbarui.');
    }

    private function form(Request $request, ?Opportunity $opportunity): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/opportunities/form', [
            'opportunity' => $opportunity ? [...$opportunity->only(['customer_id', 'title', 'amount', 'stage', 'source', 'lost_reason']), 'expected_close' => $opportunity->expected_close?->toDateString()] : null,
            'options' => [
                'customers' => Customer::visibleTo($user)->orderBy('name')->pluck('name', 'id')->all(),
                'stages' => Opportunity::STAGES, 'sources' => Opportunity::SOURCES,
            ],
            'urls' => [
                'submit' => $opportunity ? route('admin.sales.opportunities.update', $opportunity) : route('admin.sales.opportunities.store'),
                'index' => route('admin.sales.opportunities.index'),
            ],
        ]);
    }

    /** @return array<string, string|null> */
    private function links(Opportunity $o, Request $request): array
    {
        $user = $request->user();
        $editable = $o->editableBy($user);

        return [
            'quote_url' => $o->isOpen() && $user->can('penjualan.kelola') ? route('admin.sales.quotations.create', ['customer_id' => $o->customer_id, 'opportunity_id' => $o->id]) : null,
            'stage_url' => $o->isOpen() && $editable ? route('admin.sales.opportunities.stage', $o) : null,
            'edit_url' => $editable ? route('admin.sales.opportunities.edit', $o) : null,
        ];
    }
}
