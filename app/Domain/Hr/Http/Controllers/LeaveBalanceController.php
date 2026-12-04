<?php

namespace App\Domain\Hr\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Staff;
use App\Http\Controllers\Controller;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class LeaveBalanceController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $hr = $user->can('cuti.kelola');
        $own = Staff::of($user);
        $employee = $hr && $request->filled('employee') ? Employee::find($request->integer('employee')) : $own;
        $type = LeaveLedger::annualType();
        $employee && LeaveLedger::ensureGranted($employee);

        return Inertia::render('admin/hr/leave-balances', [
            'isHr' => $hr,
            'employees' => $hr ? Employee::active()->orderBy('full_name')->pluck('full_name', 'id')->all() : null,
            'selected' => $employee ? (string) $employee->id : '',
            'employee' => $employee ? ['id' => $employee->id, 'name' => $employee->full_name, 'join_date' => $employee->join_date?->toDateString()] : null,
            'balance' => $employee && $type ? LeaveLedger::balance($employee, $type) : null,
            'available' => $employee && $type ? LeaveLedger::available($employee, $type) : null,
            'entries' => $employee && $type
                ? LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->orderByDesc('effective_date')->orderByDesc('id')->get()->map(fn (LeaveBalance $e) => [
                    'id' => $e->id, 'effective_date' => $e->effective_date->toDateString(), 'kind_label' => LeaveBalance::KINDS[$e->kind] ?? $e->kind, 'note' => $e->note,
                    'days' => $e->days, 'expires_on' => $e->expires_on?->toDateString(),
                ])->all() : [],
            'urls' => ['index' => route('admin.hr.leave-balances.index'), 'adjust' => $hr && $employee ? route('admin.hr.leave-balances.adjust') : null],
        ]);
    }

    /** Menambah (positif) atau mengurangi (negatif) saldo cuti tahunan; tercatat di log audit. */
    public function adjust(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'employee_id' => ['required', 'exists:employees,id'],
            'days' => ['required', 'numeric', 'not_in:0', 'between:-365,365'],
            'effective_date' => ['required', 'date'],
            'expires_on' => ['nullable', 'date', 'after_or_equal:effective_date'],
            'note' => ['required', 'string', 'max:200'],
        ], [], ['days' => 'hari', 'effective_date' => 'tanggal berlaku', 'expires_on' => 'tanggal hangus', 'note' => 'alasan']);

        $type = LeaveLedger::annualType() ?? throw new DomainException('Jenis Cuti Tahunan belum ada.');
        LeaveBalance::create([
            'employee_id' => $data['employee_id'], 'leave_type_id' => $type->id, 'kind' => 'adjustment', 'days' => $data['days'],
            'effective_date' => $data['effective_date'], 'expires_on' => $data['days'] > 0 ? ($data['expires_on'] ?? null) : null, 'note' => $data['note'],
        ]);

        return back()->with('success', 'Saldo disesuaikan.');
    }
}
