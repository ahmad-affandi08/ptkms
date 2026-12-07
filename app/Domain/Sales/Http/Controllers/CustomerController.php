<?php

namespace App\Domain\Sales\Http\Controllers;

use App\Admin\Table;
use App\Domain\Sales\Http\Requests\CustomerRequest;
use App\Domain\Sales\Models\CrmActivity;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\CustomerContact;
use App\Models\User;
use App\Support\Provinces;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends SalesController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $showDebt = $user->canAny(['faktur.kelola', 'penjualan.lihat-semua']);

        return Inertia::render('admin/sales/customers/index', [
            'table' => Table::make(Customer::visibleTo($user)->with('owner'), $request)
                ->search(['code', 'name', 'city'])
                ->sortable(['name', 'code', 'status'])
                ->defaultSort('name', 'asc')
                ->filter('status', fn ($q, $v) => $q->where('status', $v))
                ->filter('type', fn ($q, $v) => $q->where('type', $v))
                ->filter('owner_id', fn ($q, $v) => $user->can('pelanggan.lihat-semua') && $q->where('owner_id', $v))
                ->map(fn (Customer $c) => [
                    'id' => $c->id, 'code' => $c->code, 'name' => $c->name,
                    'subtitle' => collect([Customer::TYPES[$c->type] ?? null, $c->city])->filter()->implode(' · '),
                    'owner' => $c->owner?->name, 'status' => $c->status,
                    'outstanding' => $showDebt ? $c->outstanding() : null,
                    'url' => route('admin.sales.customers.show', $c),
                    'edit_url' => $c->editableBy($user) ? route('admin.sales.customers.edit', $c) : null,
                ]),
            'filterOptions' => [
                'status' => Customer::STATUSES, 'type' => Customer::TYPES,
                'owner_id' => $user->can('pelanggan.lihat-semua') ? $this->salesUsers() : null,
            ],
            'showDebt' => $showDebt,
            'urls' => ['create' => $user->can('pelanggan.kelola') ? route('admin.sales.customers.create') : null],
        ]);
    }

    public function create(Request $request): Response
    {
        $this->abortUnless($request->user()->can('pelanggan.kelola'));

        return $this->form($request, null);
    }

    public function store(CustomerRequest $request): RedirectResponse
    {
        $data = $this->payload($request, null);
        $data['owner_id'] ??= $request->user()->id;
        $customer = Customer::create($data);

        return redirect()->route('admin.sales.customers.show', $customer)->with('success', 'Pelanggan ditambahkan.');
    }

    public function show(Request $request, string $customer): Response
    {
        $user = $request->user();
        $customer = Customer::visibleTo($user)->with(['owner', 'contacts'])->findOrFail($customer);
        $canEdit = $customer->editableBy($user);
        $showCredit = $this->canSeeCredit($user);
        $showDebt = $user->canAny(['faktur.kelola', 'penjualan.lihat-semua']);

        return Inertia::render('admin/sales/customers/show', [
            'customer' => [
                'id' => $customer->id, 'code' => $customer->code, 'name' => $customer->name, 'type' => Customer::TYPES[$customer->type] ?? $customer->type,
                'status' => $customer->status, 'address' => $customer->address, 'city' => $customer->city, 'province' => Provinces::name((string) $customer->province_code),
                'phone' => $customer->phone, 'email' => $customer->email, 'npwp' => $customer->npwp, 'payment_terms_days' => $customer->payment_terms_days,
                'credit_limit' => $showCredit ? $customer->credit_limit : null, 'owner' => $customer->owner?->name, 'billing_address' => $customer->billing_address,
                'notes' => $customer->notes, 'outstanding' => $showDebt ? $customer->outstanding() : null,
            ],
            'contacts' => $customer->contacts->map(fn (CustomerContact $c) => [
                'id' => $c->id, 'name' => $c->name, 'position' => $c->position, 'phone' => $c->phone, 'email' => $c->email, 'is_primary' => $c->is_primary,
                'update_url' => $canEdit ? route('admin.sales.customers.contacts.update', [$customer, $c]) : null,
                'delete_url' => $canEdit ? route('admin.sales.customers.contacts.destroy', [$customer, $c]) : null,
            ])->values(),
            'activities' => $customer->activities()->with('user')->limit(50)->get()->map(fn (CrmActivity $a) => [
                'id' => $a->id, 'happened_at' => $a->happened_at->toDateTimeString(), 'type' => $a->type, 'summary' => $a->summary,
                'user' => $a->user?->name, 'next_follow_up' => $a->next_follow_up?->toDateString(), 'follow_up_done' => $a->follow_up_done,
            ])->values(),
            'activityTypes' => CrmActivity::TYPES,
            'urls' => [
                'index' => route('admin.sales.customers.index'),
                'edit' => $canEdit ? route('admin.sales.customers.edit', $customer) : null,
                'contacts_store' => $canEdit ? route('admin.sales.customers.contacts.store', $customer) : null,
                'activities_store' => $user->can('pelanggan.kelola') ? route('admin.sales.customers.activities.store', $customer) : null,
                'quote' => $user->can('penjualan.kelola') ? route('admin.sales.quotations.create', ['customer_id' => $customer->id]) : null,
            ],
        ]);
    }

    public function edit(Request $request, string $customer): Response
    {
        $customer = Customer::visibleTo($request->user())->findOrFail($customer);
        $this->abortUnless($customer->editableBy($request->user()));

        return $this->form($request, $customer);
    }

    public function update(CustomerRequest $request, string $customer): RedirectResponse
    {
        $customer = Customer::visibleTo($request->user())->findOrFail($customer);
        $this->abortUnless($customer->editableBy($request->user()));
        $customer->update($this->payload($request, $customer));

        return redirect()->route('admin.sales.customers.show', $customer)->with('success', 'Pelanggan disimpan.');
    }

    private function form(Request $request, ?Customer $customer): Response
    {
        $user = $request->user();

        return Inertia::render('admin/sales/customers/form', [
            'customer' => $customer ? [
                ...$customer->only(['name', 'type', 'status', 'address', 'city', 'province_code', 'phone', 'email', 'npwp', 'payment_terms_days', 'owner_id', 'billing_address', 'notes']),
                'credit_limit' => $this->canSeeCredit($user) ? $customer->credit_limit : null,
            ] : null,
            'options' => [
                'types' => Customer::TYPES, 'statuses' => Customer::STATUSES, 'provinces' => Provinces::ALL,
                'owners' => $user->can('pelanggan.lihat-semua') ? $this->salesUsers($customer?->owner_id) : null,
            ],
            'canSeeCredit' => $this->canSeeCredit($user),
            'defaultOwner' => $user->id,
            'website' => $customer && $user->can('konten.kelola') ? [
                'show_on_site' => $customer->show_on_site, 'site_url' => $customer->site_url ?? '', 'site_sort' => (int) $customer->site_sort, 'logo' => $customer->cover()['thumb'] ?? null,
            ] : null,
            'urls' => [
                'website' => $customer && $user->can('konten.kelola') ? route('admin.site.customers.website', $customer) : null,
                'submit' => $customer ? route('admin.sales.customers.update', $customer) : route('admin.sales.customers.store'),
                'index' => route('admin.sales.customers.index'),
            ],
        ]);
    }

    /**
     * Kolom yang tidak boleh diubah pengguna ini dibuang: batas kredit hanya untuk yang berwenang, pemilik hanya untuk yang melihat semua.
     *
     * @return array<string, mixed>
     */
    private function payload(CustomerRequest $request, ?Customer $customer): array
    {
        $data = $request->validated();
        $user = $request->user();
        $this->canSeeCredit($user) || $data = array_diff_key($data, ['credit_limit' => 1]);
        $user->can('pelanggan.lihat-semua') || $data = array_diff_key($data, ['owner_id' => 1]);

        return $data;
    }

    private function canSeeCredit(User $user): bool
    {
        return $user->canAny(['penjualan.diskon-bebas', 'faktur.kelola', 'penjualan.pengaturan']);
    }

    /** @return array<int|string, string> */
    private function salesUsers(?int $include = null): array
    {
        return User::permission('penjualan.kelola')->where('is_active', true)->orWhere('id', $include)->orderBy('name')->pluck('name', 'id')->all();
    }
}
