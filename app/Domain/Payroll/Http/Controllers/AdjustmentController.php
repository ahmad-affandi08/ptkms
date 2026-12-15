<?php

namespace App\Domain\Payroll\Http\Controllers;

use App\Domain\Hr\Models\Employee;
use App\Domain\Payroll\Http\Requests\AdjustmentRequest;
use App\Domain\Payroll\Models\PayrollAdjustment;
use App\Domain\Payroll\Models\PayrollRun;
use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** Penyesuaian per karyawan (bonus, THR, kasbon, potongan); setiap perubahan membuat slip yang sudah dihitung basi. */
class AdjustmentController extends Controller
{
    /**
     * Karyawan yang masuk hitungan periode ini: punya data gaji, sudah masuk, dan masih aktif atau berhenti pada atau setelah awal bulan ini (sama dengan PayrollCalculator).
     *
     * @return Collection<int, Employee>
     */
    public static function employeesFor(PayrollRun $run): Collection
    {
        $from = CarbonImmutable::create($run->year, $run->month, 1)->startOfDay();
        $to = $from->endOfMonth();

        return Employee::whereHas('compensation')
            ->where(fn ($q) => $q->whereNull('join_date')->orWhereDate('join_date', '<=', $to))
            ->where(fn ($q) => $q->where('status', 'active')->orWhereDate('end_date', '>=', $from))
            ->orderBy('full_name')->get();
    }

    public function store(AdjustmentRequest $request, PayrollRun $run): RedirectResponse
    {
        $data = $request->validated();
        DB::transaction(function () use ($run, $data, $request) {
            $run = PayrollRun::lockEditable($run);
            $run->adjustments()->create([...$data, 'taxable' => $data['kind'] === 'earning' && ($data['taxable'] ?? true), 'created_by' => $request->user()->id]);
            $this->markStale($run);
        });

        return back()->with('success', 'Penyesuaian ditambahkan. Hitung ulang periode agar slip memuatnya.');
    }

    public function destroy(PayrollRun $run, PayrollAdjustment $adjustment): RedirectResponse
    {
        abort_unless($adjustment->payroll_run_id === $run->id, 404);
        $adjustment->employee_loan_id && throw new DomainException('Cicilan pinjaman dipotong otomatis dan tidak bisa dihapus di sini.');
        DB::transaction(function () use ($run, $adjustment) {
            $run = PayrollRun::lockEditable($run);
            $adjustment->delete();
            $this->markStale($run);
        });

        return back()->with('success', 'Penyesuaian dihapus. Hitung ulang periode agar slip diperbarui.');
    }

    /** Slip yang sudah dihitung tidak lagi mencerminkan penyesuaian: kembali ke draf sampai dihitung ulang. */
    private function markStale(PayrollRun $run): void
    {
        $run->status === 'calculated' && $run->update(['status' => 'draft']);
    }
}
