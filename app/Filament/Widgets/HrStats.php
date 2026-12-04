<?php

namespace App\Filament\Widgets;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Workdays;
use App\Filament\Pages\MyAttendance;
use App\Filament\Resources\AttendanceResource;
use App\Filament\Resources\EmployeeResource;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Collection;

class HrStats extends StatsOverviewWidget
{
    // Tanpa lazy: lihat FinanceStats.
    protected static ?bool $isLazyLoaded = false;

    protected ?string $heading = 'SDM';

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->employee || $user?->canAny(['absensi.kelola', 'karyawan.kelola', 'cuti.kelola']));
    }

    /** Pengajuan (cuti, lembur, koreksi absen) yang menunggu keputusan pengguna ini. */
    private function pendingForMe(): int
    {
        $user = auth()->user();

        return LeaveRequest::with(['employee', 'type'])->whereIn('status', ['pending_manager', 'pending_hr'])->get()->filter(fn ($r) => $r->canDecideBy($user))->count()
            + OvertimeRequest::with('employee')->where('status', 'pending')->get()->filter(fn ($r) => $r->canDecideBy($user))->count()
            + AttendanceCorrection::with('employee')->where('status', 'pending')->get()->filter(fn ($r) => $r->canDecideBy($user))->count();
    }

    /**
     * Karyawan wajib absen yang hari ini hari kerjanya, jam masuknya sudah lewat, belum absen, dan tidak sedang cuti.
     *
     * @return Collection<int, string>
     */
    private function notYetIn(): Collection
    {
        $holidays = Holiday::between(today(), today());
        $present = Attendance::whereDate('date', today())->pluck('employee_id')->all();
        $onLeave = LeaveRequest::where('status', 'approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->pluck('employee_id')->all();

        return Employee::with(['schedule', 'location'])->active()->where('attendance_mode', '!=', 'exempt')->whereNotIn('id', [...$present, ...$onLeave])->orderBy('full_name')->get()
            ->filter(function (Employee $e) use ($holidays) {
                $schedule = $e->workSchedule();
                $now = now(Clock::timezone($e));

                return Workdays::isWorkday($schedule, $now, $holidays) && $schedule && $now->format('H:i:s') > $schedule->start_time;
            })->pluck('full_name');
    }

    /** @return array<int, Stat> */
    protected function getStats(): array
    {
        $user = auth()->user();
        $me = $user->employee;
        $stats = [];

        if ($me && $me->attendance_mode !== 'exempt') {
            $today = Clock::current($me);
            $stats[] = Stat::make('Absen hari ini', $today?->clock_in_at ? $today->localIn()->format('H:i').($today->clock_out_at ? ' – '.$today->localOut()->format('H:i') : '') : 'Belum absen')
                ->description($today?->late_minutes ? "Terlambat {$today->late_minutes} menit" : 'Buka Absensi Saya')->color($today?->clock_in_at ? 'success' : 'warning')
                ->url(MyAttendance::getUrl());
        }
        if ($me && ($annual = LeaveLedger::annualType())) {
            LeaveLedger::ensureGranted($me);
            $stats[] = Stat::make('Saldo cuti tahunan', LeaveLedger::available($me, $annual).' hari')->description($me->join_date ? 'Tersedia untuk diajukan' : 'Tanggal masuk belum diisi SDM');
        }
        if (($pending = $this->pendingForMe()) > 0) {
            $stats[] = Stat::make('Menunggu persetujuan Anda', $pending)->description('Cuti, lembur, koreksi absen')->color('warning');
        }

        if ($user->can('absensi.kelola')) {
            $active = Employee::active()->where('attendance_mode', '!=', 'exempt')->count();
            $in = Attendance::whereDate('date', today())->whereNotNull('clock_in_at')->count();
            $onLeave = LeaveRequest::where('status', 'approved')->whereDate('start_date', '<=', today())->whereDate('end_date', '>=', today())->count();
            $stats[] = Stat::make('Hadir hari ini', "$in / $active")->description("$onLeave sedang cuti/izin")->color('success');
            $missing = $this->notYetIn();
            $missing->isNotEmpty() && $stats[] = Stat::make('Belum absen masuk', $missing->count())->description($missing->take(3)->implode(', ').($missing->count() > 3 ? ' dan lainnya' : ''))->color('warning')->url(AttendanceResource::getUrl());
        }
        if ($user->can('karyawan.kelola')) {
            $soon = Employee::active()->whereNotNull('contract_end_date')->whereBetween('contract_end_date', [today(), today()->addDays(30)])->count();
            $stats[] = Stat::make('Kontrak berakhir ≤ 30 hari', $soon)->description('Tentukan perpanjangan atau berhenti')->color($soon ? 'danger' : 'gray')->url(EmployeeResource::getUrl());
        }

        return $stats;
    }
}
