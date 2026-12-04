<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Http\Requests\ContractRequest;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeContract;
use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

class ContractController extends Controller
{
    public function store(ContractRequest $request, Employee $employee): RedirectResponse
    {
        $employee->contracts()->create($request->validated());

        return back()->with('success', 'Kontrak ditambahkan.');
    }

    public function update(ContractRequest $request, EmployeeContract $contract): RedirectResponse
    {
        $contract->update($request->validated());

        return back()->with('success', 'Kontrak disimpan.');
    }

    public function destroy(EmployeeContract $contract): RedirectResponse
    {
        $contract->delete();

        return back()->with('success', 'Kontrak dihapus.');
    }
}
