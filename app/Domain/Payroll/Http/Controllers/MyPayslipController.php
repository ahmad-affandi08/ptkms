<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Hr\Support\Staff;
use App\Domain\Payroll\Models\Payslip;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Daftar slip gaji milik karyawan yang sedang masuk (hanya dari periode yang sudah disetujui); tanpa izin khusus. */
class MyPayslipController extends Controller
{
    public function index(Request $request): Response
    {
        $employee = Staff::of($request->user()) ?? abort(404);

        $rows = Payslip::where('employee_id', $employee->id)->whereHas('run', fn ($q) => $q->published())->with('run')->get()
            ->sortByDesc(fn (Payslip $p) => $p->run->year * 100 + $p->run->month)->take(60)
            ->map(fn (Payslip $p) => [
                'id' => $p->id, 'period' => PayslipController::period($p->run), 'net_pay' => (float) $p->net_pay,
                'pay_date' => $p->run->pay_date ? Carbon::parse($p->run->pay_date)->toDateString() : null, 'paid' => $p->run->status === 'paid', 'url' => route('admin.payroll.payslips.show', $p),
            ])->values()->all();

        return Inertia::render('admin/payroll/my-payslips/index', ['name' => $employee->full_name, 'rows' => $rows]);
    }
}
