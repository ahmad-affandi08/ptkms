<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Admin\Table;
use App\Domain\Payroll\Http\Requests\PayrollComponentRequest;
use App\Domain\Payroll\Models\CompensationItem;
use App\Domain\Payroll\Models\PayrollComponent;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Komponen tunjangan tetap per karyawan (jabatan, transport, makan, dan sebagainya). */
class PayrollComponentController extends Controller
{
    public function index(Request $request): Response
    {
        $manage = (bool) $request->user()?->can('gaji.kelola');
        $used = CompensationItem::query()->selectRaw('count(*)')->whereColumn('component_id', 'payroll_components.id');

        return Inertia::render('admin/payroll/components/index', [
            'table' => Table::make(PayrollComponent::query()->select('payroll_components.*')->selectSub($used, 'employees_count'), $request)
                ->search(['code', 'name'])->sortable(['code', 'name'])->defaultSort('code', 'asc')
                ->filter('is_active', fn ($q, $v) => $q->where('is_active', $v === '1'))
                ->map(fn (PayrollComponent $c) => [
                    'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'in_wage' => $c->in_wage, 'taxable' => $c->taxable, 'is_active' => $c->is_active,
                    'employees_count' => (int) $c->getAttribute('employees_count'),
                    'update_url' => $manage ? route('admin.payroll.components.update', $c) : null,
                    'destroy_url' => $manage ? route('admin.payroll.components.destroy', $c) : null,
                ]),
            'filterOptions' => ['is_active' => ['1' => 'Aktif', '0' => 'Nonaktif']],
            'can' => ['manage' => $manage],
            'urls' => ['store' => $manage ? route('admin.payroll.components.store') : null],
        ]);
    }

    public function store(PayrollComponentRequest $request): RedirectResponse
    {
        PayrollComponent::create($request->validated());

        return back()->with('success', 'Komponen gaji ditambahkan.');
    }

    public function update(PayrollComponentRequest $request, PayrollComponent $component): RedirectResponse
    {
        $component->update($request->validated());

        return back()->with('success', 'Komponen gaji disimpan.');
    }

    public function destroy(PayrollComponent $component): RedirectResponse
    {
        $count = CompensationItem::where('component_id', $component->id)->count();
        $count > 0 && throw new DomainException("Komponen {$component->name} dipakai {$count} karyawan sehingga tidak bisa dihapus. Nonaktifkan saja bila tidak dipakai lagi.");
        $component->delete();

        return back()->with('success', 'Komponen gaji dihapus.');
    }
}
