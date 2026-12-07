<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Cache;

/** Saldo cuti dihitung dari buku besar hak (+) dan pemakaian (-); pemakaian memakai hak yang paling dulu hangus. */
final class LeaveLedger
{
    public static function annualType(): ?LeaveType
    {
        return LeaveType::where('code', 'ANNUAL')->first();
    }

    /**
     * Seperti ensureGranted, tetapi paling banyak sekali per permintaan: dasbor memanggilnya dari beberapa jalur (kartu, tugas, menu) dan tiap
     * panggilan menulis ke database pada permintaan GET.
     */
    public static function ensureGrantedOnce(Employee $employee): void
    {
        // Penyimpanan 'array' hidup selama satu permintaan (dan satu aplikasi uji), jadi tidak ada keadaan yang tertinggal antar-permintaan.
        Cache::store('array')->add("leave.granted.{$employee->id}", true) && self::ensureGranted($employee);
    }

    /**
     * Hak cuti tahunan muncul tiap ulang tahun masa kerja (paling cepat setelah 12 bulan, UU 13/2003 Pasal 79).
     * Aman dipanggil berulang: satu hak per tahun masa kerja.
     */
    public static function ensureGranted(Employee $employee, ?CarbonInterface $asOf = null): void
    {
        $type = self::annualType();
        $asOf ??= now();
        if (! $type || ! $employee->join_date || $employee->status !== 'active') {
            return;
        }

        $expiry = (int) HrSettings::get('leave_expiry_months');
        for ($year = 1; $employee->join_date->copy()->addYears($year)->lte($asOf); $year++) {
            $anniversary = $employee->join_date->copy()->addYears($year);
            LeaveBalance::firstOrCreate(
                ['employee_id' => $employee->id, 'leave_type_id' => $type->id, 'kind' => 'grant', 'period' => $year],
                ['days' => (float) HrSettings::get('annual_days'), 'effective_date' => $anniversary, 'expires_on' => $expiry ? $anniversary->copy()->addMonths($expiry) : null, 'note' => "Hak cuti tahunan masa kerja tahun ke-$year"],
            );
        }
    }

    /**
     * Saldo yang masih bisa dipakai pada tanggal itu. Tiap pemakaian mengambil hak yang paling cepat hangus di antara yang
     * masih berlaku pada hari pemakaian; hak yang lewat tanggal hangus tanpa terpakai tidak dihitung.
     */
    public static function balance(Employee $employee, LeaveType $type, ?CarbonInterface $asOf = null): float
    {
        $asOf = ($asOf ?? now())->copy()->startOfDay();
        $entries = LeaveBalance::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->whereDate('effective_date', '<=', $asOf)->orderBy('effective_date')->orderBy('id')->get();

        $grants = $entries->where('days', '>', 0)->values();
        $left = $grants->mapWithKeys(fn (LeaveBalance $g) => [$g->id => $g->days])->all();
        foreach ($entries->where('days', '<', 0) as $usage) {
            $need = abs($usage->days);
            $valid = $grants->filter(fn (LeaveBalance $g) => $left[$g->id] > 0 && $g->effective_date->lte($usage->effective_date) && (! $g->expires_on || $g->expires_on->gte($usage->effective_date)))
                ->sortBy(fn (LeaveBalance $g) => $g->expires_on ? $g->expires_on->getTimestamp() : PHP_INT_MAX);
            foreach ($valid as $grant) {
                $take = min($need, $left[$grant->id]);
                $left[$grant->id] -= $take;
                $need -= $take;
            }
        }

        return round((float) $grants->sum(fn (LeaveBalance $g) => $g->expires_on && $g->expires_on->lt($asOf) ? 0 : $left[$g->id]), 1);
    }

    /** Saldo dikurangi pengajuan yang masih menunggu keputusan, supaya tidak bisa diajukan melebihi hak. */
    public static function available(Employee $employee, LeaveType $type, ?CarbonInterface $asOf = null): float
    {
        self::ensureGranted($employee);
        $pending = (float) LeaveRequest::where('employee_id', $employee->id)->where('leave_type_id', $type->id)->whereIn('status', ['pending_manager', 'pending_hr'])->sum('days');

        return round(self::balance($employee, $type, $asOf) - $pending, 1);
    }
}
