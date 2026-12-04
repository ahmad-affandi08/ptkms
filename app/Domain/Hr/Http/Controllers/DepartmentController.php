<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\DepartmentRequest;
use App\Domain\Hr\Models\Department;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DepartmentController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/hr/departments/index', [
            'table' => Table::make(Department::withCount('employees'), $request)
                ->search(['name', 'code'])->sortable(['name', 'employees_count'])->defaultSort('name')
                ->map(fn (Department $d) => [
                    'id' => $d->id, 'name' => $d->name, 'code' => $d->code, 'employees_count' => $d->employees_count,
                    'update_url' => route('admin.hr.departments.update', $d),
                    'destroy_url' => $d->employees_count ? null : route('admin.hr.departments.destroy', $d),
                ]),
            'urls' => ['store' => route('admin.hr.departments.store')],
        ]);
    }

    public function store(DepartmentRequest $request): RedirectResponse
    {
        Department::create($request->validated());

        return back()->with('success', 'Departemen ditambahkan.');
    }

    public function update(DepartmentRequest $request, Department $department): RedirectResponse
    {
        $department->update($request->validated());

        return back()->with('success', 'Departemen disimpan.');
    }

    public function destroy(Department $department): RedirectResponse
    {
        $department->employees()->exists() && throw new DomainException('Departemen masih dipakai karyawan.');
        $department->delete();

        return back()->with('success', 'Departemen dihapus.');
    }
}
