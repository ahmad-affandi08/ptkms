<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Sales\Http\Requests\CrmActivityRequest;
use App\Domain\Sales\Http\Requests\CustomerRequest;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\CustomerContact;
use App\Domain\Sales\Models\Opportunity;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Prospek penjualan di ponsel: funnel, daftar, detail, dan tambah prospek. Aturan dan batas lihat sama dengan layar desktop. */
class ProspekController extends Controller
{
    private const LIMIT = 100;

    public function index(Request $request): Response
    {
        $user = $this->user($request);
        $stage = $request->string('tahap')->value();
        $stage = array_key_exists($stage, Opportunity::STAGES) ? $stage : null;

        $totals = Opportunity::visibleTo($user)->selectRaw('stage, COUNT(*) as n, COALESCE(SUM(amount), 0) as total')->groupBy('stage')->get()->keyBy('stage');
        $items = Opportunity::visibleTo($user)->with(['customer', 'owner'])
            ->when($stage, fn ($q) => $q->where('stage', $stage), fn ($q) => $q->whereNotIn('stage', ['won', 'lost']))
            ->orderByRaw('expected_close IS NULL, expected_close')->latest('id')->limit(self::LIMIT + 1)->get();

        return Inertia::render('admin/m/prospek/index', [
            'stage' => $stage,
            'funnel' => collect(Opportunity::STAGES)->map(fn (string $label, string $key) => [
                'key' => $key, 'label' => $label, 'count' => (int) ($totals->get($key)?->getAttribute('n') ?? 0), 'total' => (float) ($totals->get($key)?->getAttribute('total') ?? 0),
            ])->values(),
            'items' => $items->take(self::LIMIT)->map(fn (Opportunity $o) => [
                'id' => $o->id, 'title' => $o->title, 'customer' => $o->customer->name, 'stage' => Opportunity::STAGES[$o->stage] ?? $o->stage, 'amount' => $o->amount,
                'expected_close' => $o->expected_close?->toDateString(), 'overdue' => $o->isOpen() && $o->expected_close?->lt(Biz::today()),
                'owner' => $o->owner_id === $user->id ? null : $o->owner?->name, 'url' => route('admin.mobile.prospek.show', $o->id),
            ])->values(),
            'more' => $items->count() > self::LIMIT,
            'urls' => ['index' => route('admin.mobile.prospek.index'), 'create' => $user->can('penjualan.kelola') ? route('admin.mobile.prospek.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $user = $this->user($request);
        abort_unless($user->can('penjualan.kelola'), 403);

        return Inertia::render('admin/m/prospek/form', [
            'customers' => Customer::visibleTo($user)->orderBy('name')->get(['id', 'name'])->map(fn (Customer $c) => ['value' => (string) $c->id, 'label' => $c->name])->values(),
            'can_add_customer' => $user->can('pelanggan.kelola'),
            'types' => Customer::TYPES, 'sources' => Opportunity::SOURCES,
            'urls' => ['index' => route('admin.mobile.prospek.index'), 'store' => route('admin.mobile.prospek.store')],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $user = $this->user($request);
        abort_unless($user->can('penjualan.kelola'), 403);
        $new = $request->boolean('new_customer');
        abort_if($new && ! $user->can('pelanggan.kelola'), 403);

        $data = $request->validate([
            'customer_id' => $new ? ['exclude'] : ['required', Rule::in(Customer::visibleTo($user)->pluck('id')->all())],
            'customer_name' => $new ? ['required', 'string', 'max:160', CustomerRequest::uniqueName()] : ['exclude'],
            'customer_type' => $new ? ['required', Rule::in(array_keys(Customer::TYPES))] : ['exclude'],
            'title' => ['required', 'string', 'max:160'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:9999999999999'],
            'expected_close' => ['nullable', 'date'],
            'source' => ['nullable', Rule::in(array_keys(Opportunity::SOURCES))],
        ], [], ['customer_id' => 'pelanggan', 'customer_name' => 'nama pelanggan', 'title' => 'judul', 'amount' => 'nilai']);

        $opportunity = DB::transaction(fn () => Opportunity::create([
            'customer_id' => $new ? Customer::create(['name' => $data['customer_name'], 'type' => $data['customer_type'], 'owner_id' => $user->id])->id : $data['customer_id'],
            'title' => $data['title'], 'amount' => $data['amount'] ?? 0, 'expected_close' => $data['expected_close'] ?? null, 'source' => $data['source'] ?? null, 'owner_id' => $user->id,
        ]));

        return redirect()->route('admin.mobile.prospek.show', $opportunity)->with('success', 'Prospek ditambahkan.');
    }

    public function show(Request $request, string $opportunity): Response
    {
        $user = $this->user($request);
        $o = Opportunity::visibleTo($user)->with(['customer.contacts', 'owner'])->findOrFail($opportunity);
        // Kontak mengikuti batas lihat pelanggan, bukan batas lihat prospek.
        $seesCustomer = Customer::visibleTo($user)->whereKey($o->customer_id)->exists();

        return Inertia::render('admin/m/prospek/show', [
            'opportunity' => [
                'title' => $o->title, 'stage' => $o->stage, 'amount' => $o->amount, 'expected_close' => $o->expected_close?->toDateString(),
                'source' => Opportunity::SOURCES[$o->source] ?? $o->source, 'lost_reason' => $o->lost_reason, 'owner' => $o->owner?->name,
                'customer' => $o->customer->name, 'open' => $o->isOpen(),
            ],
            'stages' => Opportunity::STAGES,
            'contacts' => ! $seesCustomer ? [] : collect([['name' => $o->customer->name, 'position' => 'Nomor kantor', 'phone' => $o->customer->phone]])
                ->concat($o->customer->contacts->sortByDesc('is_primary')->map(fn (CustomerContact $c) => $c->only(['name', 'position', 'phone'])))
                ->filter(fn (array $c) => filled($c['phone']))->values(),
            'activities' => CrmActivity::visibleTo($user)->with('user')->where('customer_id', $o->customer_id)->latest('happened_at')->limit(10)->get()->map(fn (CrmActivity $a) => [
                'id' => $a->id, 'type' => CrmActivity::TYPES[$a->type] ?? $a->type, 'summary' => $a->summary, 'date' => $a->happened_at->toDateString(), 'user' => $a->user?->name,
                'next_follow_up' => $a->next_follow_up?->toDateString(), 'done' => $a->follow_up_done,
                'done_url' => $a->next_follow_up && ! $a->follow_up_done && ($a->user_id === $user->id || $user->can('penjualan.lihat-semua')) ? route('admin.sales.crm-activities.done', $a->id) : null,
            ]),
            'activity_form' => $user->can('pelanggan.kelola') && $seesCustomer ? [
                'url' => route('admin.mobile.prospek.activity', $o->id), 'customer_id' => $o->customer_id, 'now' => now()->format('Y-m-d H:i:00'), 'today' => Biz::today()->toDateString(), 'types' => CrmActivity::TYPES,
            ] : null,
            'stage_url' => $o->isOpen() && $o->editableBy($user) ? route('admin.sales.opportunities.stage', $o->id) : null,
            'back_url' => route('admin.mobile.prospek.index'),
        ]);
    }

    public function activity(CrmActivityRequest $request, string $opportunity): RedirectResponse
    {
        $user = $this->user($request);
        $o = Opportunity::visibleTo($user)->findOrFail($opportunity);
        abort_unless(Customer::visibleTo($user)->whereKey($o->customer_id)->exists(), 403);
        CrmActivity::create([...$request->validated(), 'customer_id' => $o->customer_id, 'opportunity_id' => $o->id, 'user_id' => $user->id]);

        return back()->with('success', 'Aktivitas dicatat.');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
