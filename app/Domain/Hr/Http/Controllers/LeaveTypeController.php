<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Admin\Table;
use App\Domain\Hr\Http\Requests\LeaveTypeRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeaveTypeController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('admin/hr/leave-types/index', [
            'table' => Table::make(LeaveType::query(), $request)
                ->search(['name', 'code', 'basis'])->sortable(['name', 'max_days'])->defaultSort('sort', 'asc')
                ->map(fn (LeaveType $t) => [
                    'id' => $t->id, 'name' => $t->name, 'code' => $t->code, 'basis' => $t->basis, 'is_paid' => $t->is_paid, 'uses_balance' => $t->uses_balance,
                    'max_days' => $t->max_days, 'attachment_after_days' => $t->attachment_after_days, 'counts_calendar_days' => $t->counts_calendar_days,
                    'gender' => $t->gender, 'is_active' => $t->is_active, 'locked_code' => $t->code === 'ANNUAL',
                    'update_url' => route('admin.hr.leave-types.update', $t),
                    'destroy_url' => $t->code !== 'ANNUAL' && ! $t->leaveRequestsExist() ? route('admin.hr.leave-types.destroy', $t) : null,
                ]),
            'urls' => ['store' => route('admin.hr.leave-types.store')],
        ]);
    }

    public function store(LeaveTypeRequest $request): RedirectResponse
    {
        LeaveType::create($request->validated());

        return back()->with('success', 'Jenis cuti ditambahkan.');
    }

    public function update(LeaveTypeRequest $request, LeaveType $leaveType): RedirectResponse
    {
        $data = $request->validated();
        $leaveType->code === 'ANNUAL' && $data['code'] = 'ANNUAL'; // kode Cuti Tahunan dipakai aturan saldo; tidak boleh diubah
        $leaveType->update($data);

        return back()->with('success', 'Jenis cuti disimpan.');
    }

    public function destroy(LeaveType $leaveType): RedirectResponse
    {
        ($leaveType->code === 'ANNUAL' || $leaveType->leaveRequestsExist()) && throw new DomainException('Jenis cuti ini tidak bisa dihapus.');
        $leaveType->delete();

        return back()->with('success', 'Jenis cuti dihapus.');
    }
}
