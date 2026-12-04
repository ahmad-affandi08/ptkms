<?php

namespace App\Domain\Purchasing\Http\Controllers;

use App\Admin\Table;
use App\Domain\Purchasing\Http\Requests\SupplierRequest;
use App\Domain\Purchasing\Models\Supplier;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Pemasok tidak dihapus (tagihan dan pesanan memakainya): nonaktifkan saja. Rekening bank hanya tampil di formulir bagi pemegang izin pemasok.kelola. */
class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $debt = $user->canAny(['hutang.kelola', 'hutang.setujui']);
        $manage = $user->can('pemasok.kelola');
        // Seperti panel lama, daftar awalnya hanya pemasok aktif ("Semua" menampilkan yang nonaktif juga).
        $request->query->set('filters', ['active' => 'yes', ...(array) $request->query('filters', [])]);

        return Inertia::render('admin/purchasing/suppliers/index', [
            'table' => Table::make(Supplier::query(), $request)
                ->search(['code', 'name', 'contact_person', 'phone'])
                ->sortable(['code', 'name'])
                ->defaultSort('name', 'asc')
                ->filter('active', fn ($q, $v) => $v === 'all' ?: $q->where('is_active', $v === 'yes'))
                ->map(fn (Supplier $s) => [
                    'id' => $s->id, 'code' => $s->code, 'name' => $s->name, 'contact' => collect([$s->contact_person, $s->phone])->filter()->implode(' · '), 'terms' => $s->payment_terms_days,
                    'outstanding' => $debt ? $s->outstanding() : null, 'is_active' => $s->is_active, 'url' => $manage ? route('admin.purchasing.suppliers.edit', $s) : null,
                ])->get(),
            'filterOptions' => ['active' => ['yes' => 'Aktif', 'no' => 'Nonaktif', 'all' => 'Semua']],
            'show_debt' => $debt,
            'urls' => ['create' => $manage ? route('admin.purchasing.suppliers.create') : null],
        ]);
    }

    public function create(): Response
    {
        return $this->form(new Supplier(['payment_terms_days' => 30, 'is_active' => true]));
    }

    public function store(SupplierRequest $request): RedirectResponse
    {
        Supplier::create($request->validated());

        return redirect()->route('admin.purchasing.suppliers.index')->with('success', 'Pemasok ditambahkan.');
    }

    public function edit(Supplier $supplier): Response
    {
        return $this->form($supplier);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update($request->validated());

        return redirect()->route('admin.purchasing.suppliers.index')->with('success', 'Pemasok disimpan.');
    }

    private function form(Supplier $supplier): Response
    {
        return Inertia::render('admin/purchasing/suppliers/form', [
            'supplier' => [
                'name' => $supplier->name ?? '', 'npwp' => $supplier->npwp ?? '', 'payment_terms_days' => (int) $supplier->payment_terms_days, 'contact_person' => $supplier->contact_person ?? '',
                'phone' => $supplier->phone ?? '', 'email' => $supplier->email ?? '', 'city' => $supplier->city ?? '', 'address' => $supplier->address ?? '', 'bank_name' => $supplier->bank_name ?? '',
                'bank_account' => $supplier->bank_account ?? '', 'bank_holder' => $supplier->bank_holder ?? '', 'is_active' => (bool) $supplier->is_active, 'notes' => $supplier->notes ?? '',
            ],
            'urls' => ['index' => route('admin.purchasing.suppliers.index'), 'save' => $supplier->exists ? route('admin.purchasing.suppliers.update', $supplier) : route('admin.purchasing.suppliers.store')],
        ]);
    }
}
