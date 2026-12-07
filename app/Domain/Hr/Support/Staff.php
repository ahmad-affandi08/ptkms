<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Hubungan pengguna dengan data karyawan: layanan mandiri butuh karyawan aktif, bukan izin. */
final class Staff
{
    /** Karyawan aktif yang terhubung ke akun ini. */
    public static function of(?User $user): ?Employee
    {
        $employee = $user?->employee;

        return $employee?->status === 'active' ? $employee : null;
    }

    /**
     * Pengajuan yang menunggu keputusan pengguna ini, dihitung di SQL dengan aturan yang sama seperti canDecideBy() tiap model:
     * pemegang izin penuh memutuskan semuanya, pemegang izin tim hanya milik bawahannya, dan tidak ada yang memutuskan pengajuannya sendiri.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $allStatuses  status yang bisa diputuskan pemegang izin penuh
     */
    private static function decidable(Builder $query, User $user, string $all, string $team, array $allStatuses, string $teamStatus): int
    {
        $me = $user->employee;
        $query->when($me, fn (Builder $q) => $q->where('employee_id', '!=', $me?->id));

        return match (true) {
            $user->can($all) => $query->whereIn('status', $allStatuses)->count(),
            $user->can($team) && $me !== null => $query->where('status', $teamStatus)->whereIn('employee_id', $me->subordinateIds())->count(),
            default => 0,
        };
    }

    /** Pengajuan cuti yang menunggu keputusan pengguna ini. */
    public static function pendingLeave(User $user): int
    {
        return self::decidable(LeaveRequest::query(), $user, 'cuti.kelola', 'cuti.setujui-tim', ['pending_manager', 'pending_hr'], 'pending_manager');
    }

    public static function pendingOvertime(User $user): int
    {
        return self::decidable(OvertimeRequest::query(), $user, 'lembur.kelola', 'lembur.setujui-tim', ['pending'], 'pending');
    }

    public static function pendingCorrections(User $user): int
    {
        return self::decidable(AttendanceCorrection::query(), $user, 'absensi.kelola', 'absensi.lihat-tim', ['pending'], 'pending');
    }

    /** Perjalanan dinas yang menunggu keputusan pengguna ini sebagai atasan yang ditunjuk (dihitung di SQL). */
    public static function pendingTrips(User $user): int
    {
        return $user->can('perjalanan.setujui') ? BusinessTrip::where(fn ($q) => $q
            ->where(fn ($a) => $a->where('status', 'pending_1')->where('approver1_id', $user->id))
            ->orWhere(fn ($b) => $b->where('status', 'pending_2')->where('approver2_id', $user->id)))->count() : 0;
    }
}
