<?php

namespace App\Domain\Hr\Console;

use App\Filament\Pages\MyAttendance;
use App\Filament\Resources\AttendanceCorrectionResource;
use App\Filament\Resources\EmployeeResource;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Models\User;
use App\Support\Bell;
use App\Domain\Hr\Support\Clock;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/** Pengingat SDM; dijadwalkan tiap 30 menit. Tiap pengingat dikirim sekali (kunci di cache). */
class HrReminders extends Command
{
    protected $signature = 'hr:remind';

    protected $description = 'Ingatkan lupa absen pulang dan kontrak yang akan berakhir';

    public function handle(): void
    {
        $this->forgottenCheckout();
        $this->contractsEnding();
    }

    /** Satu pengingat per catatan: sejam setelah jam pulang terjadwal, lalu satu lagi bila besoknya masih belum pulang. */
    private function forgottenCheckout(): void
    {
        $open = Attendance::with('employee.user')->whereNotNull('clock_in_at')->whereNull('clock_out_at')
            ->where('clock_in_at', '>=', now()->subDays(3))->get();

        foreach ($open as $attendance) {
            $user = $attendance->employee->user;
            $end = $attendance->scheduled_end ? Carbon::parse($attendance->date->toDateString().' '.$attendance->scheduled_end, $attendance->timezone) : null;
            if (! $user || ! $end || now()->lt($end->addHour())) {
                continue;
            }

            $stale = $attendance->date->lt(Clock::today($attendance->employee));
            $key = 'hr.remind.out.'.$attendance->id.($stale ? '.stale' : '');
            if (! Cache::add($key, true, now()->addDays(4))) {
                continue;
            }

            $stale
                ? Bell::send($user, 'Belum absen pulang', 'Absen pulang '.$attendance->date->translatedFormat('d M').' belum ada. Ajukan koreksi absen agar jam kerja tercatat.', AttendanceCorrectionResource::getUrl(), 'Ajukan koreksi')
                : Bell::send($user, 'Jangan lupa absen pulang', 'Jadwal pulang sudah lewat dan Anda belum absen pulang.', MyAttendance::getUrl(), 'Absen pulang');
        }
    }

    /** SDM diberi tahu 30 dan 7 hari sebelum kontrak karyawan berakhir. */
    private function contractsEnding(): void
    {
        $hr = User::permission('karyawan.kelola')->where('is_active', true)->get();

        foreach ([30, 7] as $days) {
            $date = today()->addDays($days)->toDateString();
            foreach (Employee::active()->whereDate('contract_end_date', $date)->get() as $employee) {
                if (! Cache::add("hr.remind.contract.{$employee->id}.$days.$date", true, now()->addDays(40))) {
                    continue;
                }
                $hr->each(fn (User $user) => Bell::send($user, "Kontrak berakhir $days hari lagi", "{$employee->full_name} - kontrak berakhir ".$employee->contract_end_date->translatedFormat('d M Y').'. Tentukan perpanjangan atau berhenti.', EmployeeResource::getUrl('view', ['record' => $employee])));
            }
        }
    }
}
