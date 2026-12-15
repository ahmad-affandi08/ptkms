<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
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
     * Pengajuan yang menunggu keputusan pengguna ini, dengan aturan yang sama seperti canDecideBy() tiap model:
     * pemegang izin penuh memutuskan semuanya, pemegang izin tim hanya milik bawahannya, dan tidak ada yang memutuskan pengajuannya sendiri.
     * Null bila pengguna tidak berhak memutuskan jenis ini sama sekali.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @param  list<string>  $allStatuses  status yang bisa diputuskan pemegang izin penuh
     * @return Builder<TModel>|null
     */
    private static function decidable(Builder $query, User $user, string $all, string $team, array $allStatuses, string $teamStatus): ?Builder
    {
        $me = $user->employee;
        $query->when($me, fn (Builder $q) => $q->where('employee_id', '!=', $me?->id));

        return match (true) {
            $user->can($all) => $query->whereIn('status', $allStatuses),
            $user->can($team) && $me !== null => $query->where('status', $teamStatus)->whereIn('employee_id', $me->subordinateIds()),
            default => null,
        };
    }

    /** @return Builder<LeaveRequest>|null */
    public static function leaveQuery(User $user): ?Builder
    {
        return self::decidable(LeaveRequest::query(), $user, 'cuti.kelola', 'cuti.setujui-tim', ['pending_manager', 'pending_hr'], 'pending_manager');
    }

    /** @return Builder<OvertimeRequest>|null */
    public static function overtimeQuery(User $user): ?Builder
    {
        return self::decidable(OvertimeRequest::query(), $user, 'lembur.kelola', 'lembur.setujui-tim', ['pending'], 'pending');
    }

    /** @return Builder<EmployeeLoan>|null */
    public static function loanQuery(User $user): ?Builder
    {
        return self::decidable(EmployeeLoan::query(), $user, 'pinjaman.kelola', 'pinjaman.setujui-tim', ['pending'], 'pending');
    }

    /** @return Builder<ExpenseClaim>|null */
    public static function claimQuery(User $user): ?Builder
    {
        return self::decidable(ExpenseClaim::query(), $user, 'klaim.kelola', 'klaim.setujui-tim', ['pending'], 'pending');
    }

    /** @return Builder<AttendanceCorrection>|null */
    public static function correctionQuery(User $user): ?Builder
    {
        return self::decidable(AttendanceCorrection::query(), $user, 'absensi.kelola', 'absensi.lihat-tim', ['pending'], 'pending');
    }

    /**
     * Perjalanan dinas yang menunggu keputusan pengguna ini sebagai atasan yang ditunjuk (tahap 1 atau 2).
     *
     * @return Builder<BusinessTrip>|null
     */
    public static function tripQuery(User $user): ?Builder
    {
        return $user->can('perjalanan.setujui') ? BusinessTrip::where(fn ($q) => $q
            ->where(fn ($a) => $a->where('status', 'pending_1')->where('approver1_id', $user->id))
            ->orWhere(fn ($b) => $b->where('status', 'pending_2')->where('approver2_id', $user->id))) : null;
    }

    /** Pengajuan cuti yang menunggu keputusan pengguna ini. */
    public static function pendingLeave(User $user): int
    {
        return self::leaveQuery($user)?->count() ?? 0;
    }

    public static function pendingOvertime(User $user): int
    {
        return self::overtimeQuery($user)?->count() ?? 0;
    }

    public static function pendingLoans(User $user): int
    {
        return self::loanQuery($user)?->count() ?? 0;
    }

    public static function pendingClaims(User $user): int
    {
        return self::claimQuery($user)?->count() ?? 0;
    }

    public static function pendingCorrections(User $user): int
    {
        return self::correctionQuery($user)?->count() ?? 0;
    }

    /** Perjalanan dinas yang menunggu keputusan pengguna ini sebagai atasan yang ditunjuk (dihitung di SQL). */
    public static function pendingTrips(User $user): int
    {
        return self::tripQuery($user)?->count() ?? 0;
    }
}
