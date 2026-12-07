<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Models\User;

/** Hubungan pengguna dengan data karyawan: layanan mandiri butuh karyawan aktif, bukan izin. */
final class Staff
{
    /** Karyawan aktif yang terhubung ke akun ini. */
    public static function of(?User $user): ?Employee
    {
        $employee = $user?->employee;

        return $employee?->status === 'active' ? $employee : null;
    }

    /** Pengajuan cuti yang menunggu keputusan pengguna ini. */
    public static function pendingLeave(User $user): int
    {
        return LeaveRequest::visibleTo($user)->with(['employee', 'type'])->whereIn('status', ['pending_manager', 'pending_hr'])->get()->filter(fn (LeaveRequest $r) => $r->canDecideBy($user))->count();
    }

    public static function pendingOvertime(User $user): int
    {
        return OvertimeRequest::visibleTo($user)->with('employee')->where('status', 'pending')->get()->filter(fn (OvertimeRequest $r) => $r->canDecideBy($user))->count();
    }

    public static function pendingCorrections(User $user): int
    {
        return AttendanceCorrection::visibleTo($user)->with('employee')->where('status', 'pending')->get()->filter(fn (AttendanceCorrection $r) => $r->canDecideBy($user))->count();
    }

    /** Perjalanan dinas yang menunggu keputusan pengguna ini sebagai atasan yang ditunjuk (dihitung di SQL). */
    public static function pendingTrips(User $user): int
    {
        return $user->can('perjalanan.setujui') ? BusinessTrip::where(fn ($q) => $q
            ->where(fn ($a) => $a->where('status', 'pending_1')->where('approver1_id', $user->id))
            ->orWhere(fn ($b) => $b->where('status', 'pending_2')->where('approver2_id', $user->id)))->count() : 0;
    }
}
