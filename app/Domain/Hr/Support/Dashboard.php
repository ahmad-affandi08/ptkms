<?php

namespace App\Domain\Hr\Support;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveRequest;
use App\Models\User;
use App\Support\Biz;
use Illuminate\Support\Facades\DB;

/** Isi dasbor SDM: layanan mandiri bagi karyawan, antrean persetujuan, dan ringkasan kehadiran bagi pengelola. */
final class Dashboard
{
    /** @return array{kpis?: list<array<string, mixed>>, tasks?: list<array<string, mixed>>, charts?: list<array<string, mixed>>} */
    public static function for(User $user): array
    {
        $me = Staff::of($user);
        if (! $me && ! $user->canAny(['absensi.kelola', 'karyawan.kelola', 'cuti.kelola'])) {
            return [];
        }

        $kpis = $me ? self::selfService($me) : [];
        $charts = [];
        if ($user->can('absensi.kelola')) {
            $kpis[] = self::presentToday();
            $charts[] = self::attendanceChart();
        }

        return ['kpis' => $kpis, 'tasks' => self::tasks($user), 'charts' => $charts];
    }

    /**
     * Karyawan wajib absen yang hari ini hari kerjanya, jam masuknya sudah lewat, belum absen, dan tidak sedang cuti.
     *
     * @return list<string>
     */
    public static function notYetIn(): array
    {
        $holidays = Holiday::between(Biz::today(), Biz::today());
        $present = Attendance::whereDate('date', Biz::today())->pluck('employee_id')->all();
        $onLeave = LeaveRequest::where('status', 'approved')->whereDate('start_date', '<=', Biz::today())->whereDate('end_date', '>=', Biz::today())->pluck('employee_id')->all();

        return array_values(Employee::with(['schedule', 'location', 'shifts' => fn ($q) => $q->whereDate('date', Biz::today())->with('workSchedule')])->active()->where('attendance_mode', '!=', 'exempt')->whereNotIn('id', [...$present, ...$onLeave])->orderBy('full_name')->get()
            ->filter(function (Employee $e) use ($holidays) {
                $now = now(Clock::timezone($e));
                $schedule = $e->scheduleOn($now);

                return Workdays::isWorkdayFor($e, $now, $holidays) && $schedule && $now->format('H:i:s') > $schedule->start_time;
            })->map(fn (Employee $e): string => $e->full_name)->all());
    }

    /** @return list<array<string, mixed>> */
    private static function selfService(Employee $me): array
    {
        $kpis = [];
        if ($me->attendance_mode !== 'exempt') {
            $today = Clock::current($me);
            $kpis[] = [
                'label' => 'Absen hari ini',
                'value' => $today?->clock_in_at ? $today->localIn()->format('H:i').($today->clock_out_at ? ' – '.$today->localOut()->format('H:i') : '') : 'Belum absen',
                'hint' => $today?->late_minutes ? "Terlambat {$today->late_minutes} menit" : 'Buka Absen Saya',
                'tone' => $today?->clock_in_at ? 'good' : 'warn', 'url' => route('admin.hr.my-attendance.index'), 'priority' => 30,
            ];
        }
        if ($annual = LeaveLedger::annualType()) {
            LeaveLedger::ensureGrantedOnce($me);
            $kpis[] = [
                'label' => 'Saldo cuti tahunan', 'value' => LeaveLedger::available($me, $annual).' hari',
                'hint' => $me->join_date ? 'Tersedia untuk diajukan' : 'Tanggal masuk belum diisi SDM',
                'url' => route('admin.hr.leave-requests.index'), 'priority' => 31,
            ];
        }

        return $kpis;
    }

    /** @return array<string, mixed> */
    private static function presentToday(): array
    {
        $required = Employee::active()->where('attendance_mode', '!=', 'exempt');
        $in = Attendance::whereDate('date', Biz::today())->whereNotNull('clock_in_at')->whereIn('employee_id', (clone $required)->select('id'))->count();
        $onLeave = LeaveRequest::where('status', 'approved')->whereDate('start_date', '<=', Biz::today())->whereDate('end_date', '>=', Biz::today())->count();

        return [
            'label' => 'Hadir hari ini', 'value' => $in.' / '.$required->count(), 'hint' => "$onLeave cuti, ".count(self::notYetIn()).' belum absen',
            'url' => route('admin.hr.attendances.index'), 'tone' => 'good', 'priority' => 25,
        ];
    }

    /** @return array<string, mixed> */
    private static function attendanceChart(): array
    {
        $from = Biz::today()->subDays(13);
        $rows = DB::table('attendances')->whereBetween('date', [$from->toDateString(), Biz::today()->toDateString()])->whereNotNull('clock_in_at')
            ->selectRaw('date, COUNT(*) as hadir, SUM(late_minutes > 0) as terlambat')->groupBy('date')->get()->keyBy('date');

        $data = [];
        for ($i = 0; $i < 14; $i++) {
            $day = $from->addDays($i);
            $row = $rows[$day->toDateString()] ?? null;
            $data[] = ['tanggal' => $day->format('d/m'), 'hadir' => (int) ($row->hadir ?? 0), 'terlambat' => (int) ($row->terlambat ?? 0)];
        }

        return [
            'key' => 'kehadiran-14-hari', 'title' => 'Kehadiran 14 hari terakhir', 'type' => 'bar', 'x' => 'tanggal',
            'series' => [['name' => 'hadir', 'label' => 'Hadir', 'color' => 'green'], ['name' => 'terlambat', 'label' => 'Terlambat', 'color' => 'orange']],
            'data' => $data, 'url' => route('admin.hr.attendances.index'),
        ];
    }

    /** @return list<array<string, mixed>> */
    private static function tasks(User $user): array
    {
        $index = fn (string $route, array $filters) => route("admin.hr.$route.index", ['filters' => $filters]);
        $yesterday = Biz::today()->subDay()->toDateString();
        $tasks = [
            ['label' => 'Cuti menunggu persetujuan Anda', 'count' => Staff::pendingLeave($user), 'url' => route('admin.hr.leave-requests.index'), 'detail' => 'Pengajuan cuti dan izin'],
            ['label' => 'Lembur menunggu persetujuan Anda', 'count' => Staff::pendingOvertime($user), 'url' => $index('overtime-requests', ['status' => 'pending']), 'detail' => 'Pengajuan lembur'],
            ['label' => 'Perjalanan dinas menunggu persetujuan Anda', 'count' => Staff::pendingTrips($user), 'url' => route('admin.hr.business-trips.index', ['filters' => ['scope' => 'to_decide']]), 'detail' => 'Pengajuan perjalanan dinas dan uang muka'],
            ['label' => 'Koreksi absen menunggu persetujuan Anda', 'count' => Staff::pendingCorrections($user), 'url' => $index('attendance-corrections', ['status' => 'pending']), 'detail' => 'Pengajuan koreksi absen'],
            [
                'label' => 'Lupa absen pulang kemarin', 'url' => $index('attendances', ['no_checkout' => 1, 'date_from' => $yesterday, 'date_to' => $yesterday]), 'detail' => 'Absen masuk tanpa absen pulang',
                'count' => Attendance::visibleTo($user)->whereDate('date', $yesterday)->whereNotNull('clock_in_at')->whereNull('clock_out_at')->count(),
            ],
        ];
        $user->can('karyawan.kelola') && $tasks[] = [
            'label' => 'Kontrak karyawan berakhir ≤ 30 hari', 'url' => route('admin.hr.employees.index'), 'detail' => 'Tentukan perpanjangan atau berhenti',
            'count' => Employee::active()->whereBetween('contract_end_date', [Biz::today(), Biz::today()->addDays(30)])->count(),
        ];

        return array_values(array_map(fn (array $t) => [...$t, 'tone' => 'warn'], array_filter($tasks, fn (array $t) => $t['count'] > 0)));
    }
}
