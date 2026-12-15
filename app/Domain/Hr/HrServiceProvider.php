<?php

namespace App\Domain\Hr;

use App\Admin\DomainProvider;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\EmployeeLoan;
use App\Domain\Hr\Models\ExpenseClaim;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\Dashboard;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Staff;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Support\Facades\Route;

class HrServiceProvider extends DomainProvider
{
    protected function domain(): string
    {
        return 'hr';
    }

    public function boot(): void
    {
        parent::boot();

        // Baris di luar cakupan pengguna (bukan milik/bawahannya) tidak ditemukan: 404, bukan 403.
        $user = fn () => request()->user() ?? abort(403);
        Route::bind('employee', fn (string $id) => Employee::visibleTo($user())->findOrFail($id));
        Route::bind('attendance', fn (string $id) => Attendance::visibleTo($user())->findOrFail($id));
        Route::bind('attendance_correction', fn (string $id) => AttendanceCorrection::visibleTo($user())->findOrFail($id));
        Route::bind('leave_request', fn (string $id) => LeaveRequest::visibleTo($user())->findOrFail($id));
        Route::bind('overtime_request', fn (string $id) => OvertimeRequest::visibleTo($user())->findOrFail($id));
        Route::bind('employee_loan', fn (string $id) => EmployeeLoan::visibleTo($user())->findOrFail($id));
        Route::bind('expense_claim', fn (string $id) => ExpenseClaim::visibleTo($user())->findOrFail($id));
        Route::bind('business_trip', fn (string $id) => BusinessTrip::visibleTo($user())->findOrFail($id));
    }

    /**
     * Menu dihitung untuk pengguna yang sedang masuk: layanan mandiri (Absen Saya, cuti, lembur, koreksi) muncul bagi semua
     * karyawan aktif tanpa izin, jadi 'can' dikosongkan bagi mereka dan dipakai hanya bagi pemegang izin tanpa data karyawan.
     */
    public function nav(): array
    {
        $me = Staff::of(request()->user());
        $self = fn (array $permissions): array => $me ? [] : $permissions;
        $hr = fn (string $label, string $route, string $icon, int $sort, array $can, ?callable $badge = null): array => [
            'group' => 'SDM', 'label' => $label, 'route' => $route, 'icon' => $icon, 'can' => $can, 'sort' => $sort, 'badge' => $badge,
        ];
        $settings = fn (string $label, string $route, string $icon, int $sort): array => [
            'group' => 'Pengaturan SDM', 'label' => $label, 'route' => $route, 'icon' => $icon, 'can' => ['sdm.pengaturan'], 'sort' => $sort,
        ];

        return [
            $hr('Karyawan', 'admin.hr.employees.index', 'id', 1, ['karyawan.lihat', 'karyawan.kelola']),
            ...($me && $me->attendance_mode !== 'exempt' ? [$hr('Absen Saya', 'admin.hr.my-attendance.index', 'fingerprint', 2, [])] : []),
            $hr('Riwayat Absensi', 'admin.hr.attendances.index', 'clipboard-check', 3, $self(['absensi.kelola', 'absensi.lihat-tim'])),
            $hr('Rekap Absensi', 'admin.hr.attendance-recap.index', 'table', 4, ['absensi.kelola', 'absensi.lihat-tim']),
            $hr('Koreksi Absen', 'admin.hr.attendance-corrections.index', 'pencil', 5, $self(['absensi.kelola', 'absensi.lihat-tim']), fn (User $u) => Staff::pendingCorrections($u)),
            $hr('Cuti & Izin', 'admin.hr.leave-requests.index', 'calendar-event', 6, $self(['cuti.kelola', 'cuti.setujui-tim']), fn (User $u) => Staff::pendingLeave($u)),
            $hr('Saldo Cuti', 'admin.hr.leave-balances.index', 'scale', 7, $self(['cuti.kelola'])),
            $hr('Lembur', 'admin.hr.overtime-requests.index', 'clock', 8, $self(['lembur.kelola', 'lembur.setujui-tim']), fn (User $u) => Staff::pendingOvertime($u)),
            $hr('Klaim Biaya', 'admin.hr.expense-claims.index', 'receipt', 10, $self(['klaim.kelola', 'klaim.setujui-tim', 'klaim.cairkan']), fn (User $u) => Staff::pendingClaims($u)),
            $hr('Pinjaman Karyawan', 'admin.hr.employee-loans.index', 'cash', 11, $self(['pinjaman.kelola', 'pinjaman.setujui-tim', 'pinjaman.cairkan']), fn (User $u) => Staff::pendingLoans($u)),
            $hr('Rekrutmen', 'admin.hr.recruitment.index', 'briefcase', 15, ['rekrutmen.kelola']),
            $hr('Onboarding', 'admin.hr.onboarding.index', 'checklist', 16, ['rekrutmen.kelola']),
            $hr('Penilaian Kinerja', 'admin.hr.performance-cycles.index', 'star', 14, ['kinerja.kelola']),
            $hr('Jadwal Shift', 'admin.hr.shift-roster.index', 'calendar', 13, ['absensi.kelola']),
            $hr('Pengumuman', 'admin.hr.announcements.index', 'speakerphone', 12, ['pengumuman.kelola']),
            $hr('Perjalanan Dinas', 'admin.hr.business-trips.index', 'plane', 9, $self(['perjalanan.lihat-semua', 'perjalanan.setujui']), fn (User $u) => Staff::pendingTrips($u)),
            $settings('Departemen', 'admin.hr.departments.index', 'building', 1),
            $settings('Lokasi Kerja', 'admin.hr.work-locations.index', 'map-pin', 2),
            $settings('Jadwal Kerja', 'admin.hr.work-schedules.index', 'calendar-time', 3),
            $settings('Hari Libur', 'admin.hr.holidays.index', 'calendar', 4),
            $settings('Jenis Cuti', 'admin.hr.leave-types.index', 'tag', 5),
            $settings('Aturan Cuti & Absensi', 'admin.hr.settings.edit', 'adjustments-horizontal', 6),
            $settings('Aturan Perjalanan Dinas', 'admin.hr.trip-settings.edit', 'plane', 7),
        ];
    }

    public function search(User $user, string $term): array
    {
        return $user->canAny(['karyawan.lihat', 'karyawan.kelola'])
            ? $this->hits('Karyawan', 'id', Employee::query()->with('department'), ['employee_no', 'full_name'], $term, fn (Employee $e) => [
                'label' => $e->full_name, 'description' => trim($e->employee_no.' '.$e->department?->name), 'url' => route('admin.hr.employees.show', $e),
            ])
            : [];
    }

    public function stats(User $user): array
    {
        $me = Staff::of($user);
        if (! $me && ! $user->canAny(['absensi.kelola', 'karyawan.kelola', 'cuti.kelola'])) {
            return [];
        }

        $cards = [];
        if ($me && $me->attendance_mode !== 'exempt') {
            $today = Clock::current($me);
            $cards[] = [
                'label' => 'Absen hari ini',
                'value' => $today?->clock_in_at ? $today->localIn()->format('H:i').($today->clock_out_at ? ' – '.$today->localOut()->format('H:i') : '') : 'Belum absen',
                'description' => $today?->late_minutes ? "Terlambat {$today->late_minutes} menit" : 'Buka Absen Saya',
                'color' => $today?->clock_in_at ? 'success' : 'warning', 'url' => route('admin.hr.my-attendance.index'),
            ];
        }
        if ($me && ($annual = LeaveLedger::annualType())) {
            LeaveLedger::ensureGrantedOnce($me);
            $cards[] = [
                'label' => 'Saldo cuti tahunan', 'value' => LeaveLedger::available($me, $annual).' hari',
                'description' => $me->join_date ? 'Tersedia untuk diajukan' : 'Tanggal masuk belum diisi SDM',
            ];
        }
        $pending = Staff::pendingLeave($user) + Staff::pendingOvertime($user) + Staff::pendingCorrections($user) + Staff::pendingTrips($user);
        $pending > 0 && $cards[] = ['label' => 'Menunggu persetujuan Anda', 'value' => $pending, 'description' => 'Cuti, lembur, koreksi absen', 'color' => 'warning'];

        if ($user->can('absensi.kelola')) {
            $active = Employee::active()->where('attendance_mode', '!=', 'exempt')->count();
            $in = Attendance::whereDate('date', Biz::today())->whereNotNull('clock_in_at')->count();
            $onLeave = LeaveRequest::where('status', 'approved')->whereDate('start_date', '<=', Biz::today())->whereDate('end_date', '>=', Biz::today())->count();
            $cards[] = ['label' => 'Hadir hari ini', 'value' => "$in / $active", 'description' => "$onLeave sedang cuti/izin", 'color' => 'success'];
            $missing = Dashboard::notYetIn();
            $missing && $cards[] = [
                'label' => 'Belum absen masuk', 'value' => count($missing), 'color' => 'warning', 'url' => route('admin.hr.attendances.index'),
                'description' => implode(', ', array_slice($missing, 0, 3)).(count($missing) > 3 ? ' dan lainnya' : ''),
            ];
        }
        if ($user->can('karyawan.kelola')) {
            $soon = Employee::active()->whereNotNull('contract_end_date')->whereBetween('contract_end_date', [Biz::today(), Biz::today()->addDays(30)])->count();
            $cards[] = ['label' => 'Kontrak berakhir ≤ 30 hari', 'value' => $soon, 'description' => 'Tentukan perpanjangan atau berhenti', 'color' => $soon ? 'danger' : 'gray', 'url' => route('admin.hr.employees.index')];
        }

        return ['SDM' => $cards];
    }

    public function dashboard(User $user): array
    {
        return Dashboard::for($user);
    }
}
