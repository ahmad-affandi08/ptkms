<?php

namespace App\Domain\Mobile\Http\Controllers;

use App\Domain\Hr\Support\Staff;
use App\Domain\Payroll\Http\Controllers\PayslipController;
use App\Domain\Payroll\Models\Payslip;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Slip gaji saya: slip terbaru (atau yang dipilih) dan deretan bulan sebelumnya. Hanya periode yang sudah disetujui dan hanya milik sendiri. */
class SlipController extends Controller
{
    public function __invoke(Request $request, ?string $slipId = null): Response
    {
        $employee = Staff::of($request->user()) ?? abort(403);

        $mine = Payslip::query()->where('employee_id', $employee->id)->whereHas('run', fn ($q) => $q->published())->with('run')->get()
            ->sortByDesc(fn (Payslip $p) => $p->run->year * 100 + $p->run->month)->values();
        // Slip yang diminta harus milik sendiri dan sudah terbit; selain itu 404 (bukan membuka slip orang lain).
        $current = $slipId === null ? $mine->first() : ($mine->firstWhere('id', (int) $slipId) ?? abort(404));

        return Inertia::render('admin/m/slip', [
            'slip' => $current ? [...PayslipController::data($current), 'paid_on' => $current->run->pay_date ? Carbon::parse($current->run->pay_date)->toDateString() : null, 'pdf' => route('admin.payroll.payslips.pdf', [$current, 'download' => 1])] : null,
            'months' => $mine->take(12)->map(fn (Payslip $p) => [
                'id' => $p->id, 'label' => substr(PayslipController::MONTHS[$p->run->month], 0, 3).' '.$p->run->year, 'url' => route('admin.mobile.slip', $p->id), 'active' => $p->id === $current?->id,
            ])->all(),
        ]);
    }
}
