<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Support\Geo;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Overtime;
use App\Domain\Hr\Support\Workdays;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class HrRulesTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        // Notifikasi model memakai route('admin.hr....'); provider didaftarkan di sini karena belum ada di bootstrap/providers.php.
        $this->app->register(HrServiceProvider::class);
        // Provider yang didaftarkan setelah boot: tabel nama rute harus disegarkan agar route('admin.hr....') ditemukan.
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
    }

    private function type(string $code): LeaveType
    {
        return LeaveType::where('code', $code)->firstOrFail();
    }

    public function test_overtime_multipliers_follow_the_ministry_decree(): void
    {
        // Hari kerja: jam pertama 1,5x, berikutnya 2x.
        $this->assertSame(1.5, Overtime::weighted(1, 'workday', 5));
        $this->assertSame(3.5, Overtime::weighted(2, 'workday', 5));
        $this->assertSame(7.5, Overtime::weighted(4, 'workday', 5));
        // Libur, 5 hari kerja: 8 jam pertama 2x, jam ke-9 3x, ke-10 dst 4x.
        $this->assertSame(16.0, Overtime::weighted(8, 'rest_day', 5));
        $this->assertSame(19.0, Overtime::weighted(9, 'holiday', 5));
        $this->assertSame(23.0, Overtime::weighted(10, 'holiday', 5));
        // Libur, 6 hari kerja: 7 jam pertama 2x, jam ke-8 3x.
        $this->assertSame(17.0, Overtime::weighted(8, 'rest_day', 6));
        $this->assertSame(0.0, Overtime::weighted(0, 'workday', 5));
    }

    public function test_distance_is_measured_in_meters(): void
    {
        $this->assertSame(0, Geo::distanceMeters(-6.2, 106.8, -6.2, 106.8));
        $this->assertEqualsWithDelta(111195, Geo::distanceMeters(-6.0, 106.0, -7.0, 106.0), 200, 'satu derajat lintang kira-kira 111 km');
        $this->assertEqualsWithDelta(111, Geo::distanceMeters(-6.2, 106.8, -6.201, 106.8), 2);
    }

    public function test_workdays_skip_weekends_and_holidays(): void
    {
        Holiday::create(['date' => '2026-12-25', 'name' => 'Hari Raya Natal', 'type' => 'national']);
        $employee = Employee::factory()->create();

        // 21 Des 2026 Senin sampai 27 Des Minggu: Senin–Jumat = 5 hari, dikurangi Natal (Jumat) = 4.
        $this->assertSame(4, Workdays::count($employee->workSchedule(), Carbon::parse('2026-12-21'), Carbon::parse('2026-12-27')));
        $this->assertSame('holiday', Workdays::dayType($employee->workSchedule(), Carbon::parse('2026-12-25')));
        $this->assertSame('rest_day', Workdays::dayType($employee->workSchedule(), Carbon::parse('2026-12-26')));
        $this->assertSame('workday', Workdays::dayType($employee->workSchedule(), Carbon::parse('2026-12-24')));
    }

    public function test_annual_leave_is_granted_per_completed_year_and_only_once(): void
    {
        Carbon::setTestNow('2026-12-02');
        $new = Employee::factory()->create(['join_date' => '2026-06-01']);
        $three = Employee::factory()->create(['join_date' => '2023-12-01']);
        $annual = $this->type('ANNUAL');

        LeaveLedger::ensureGranted($new);
        $this->assertSame(0.0, LeaveLedger::balance($new, $annual), 'belum 12 bulan: belum ada hak');

        LeaveLedger::ensureGranted($three);
        LeaveLedger::ensureGranted($three);
        $this->assertSame(3, LeaveBalance::where('employee_id', $three->id)->count());
        // Hak tahun ke-1 (1 Des 2024) dan ke-2 (1 Des 2025, hangus 1 Des 2026) sudah lewat; hanya tahun ke-3 yang berlaku.
        $this->assertSame(12.0, LeaveLedger::balance($three, $annual));
        Carbon::setTestNow();
    }

    public function test_leave_usage_eats_the_oldest_balance_first_and_cancel_returns_it(): void
    {
        Carbon::setTestNow('2026-12-02');
        $hr = User::factory()->withRole(Access::SDM)->create();
        $employee = Employee::factory()->create(['join_date' => '2024-12-01']);
        $annual = $this->type('ANNUAL');

        $request = LeaveRequest::file($employee, $annual, Carbon::parse('2026-12-07'), Carbon::parse('2026-12-09'));
        $this->assertSame(3.0, $request->days);
        $this->assertSame(9.0, LeaveLedger::available($employee, $annual), 'pengajuan yang menunggu sudah mengurangi yang tersedia');

        $request->approve($hr);
        $this->assertSame('approved', $request->status);
        $this->assertSame(9.0, LeaveLedger::balance($employee, $annual, Carbon::parse('2026-12-10')));

        $request->cancel($hr);
        $this->assertSame(12.0, LeaveLedger::balance($employee, $annual, Carbon::parse('2026-12-10')));
        Carbon::setTestNow();
    }

    public function test_leave_rules_are_enforced(): void
    {
        Carbon::setTestNow('2026-12-02');
        $man = Employee::factory()->create(['gender' => 'L', 'join_date' => '2025-01-01']);
        $from = Carbon::parse('2026-12-07');

        $cases = [
            'Saldo cuti tidak cukup' => fn () => LeaveRequest::file($man, $this->type('ANNUAL'), $from, $from->copy()->addDays(20)),
            'tidak berlaku untuk Anda' => fn () => LeaveRequest::file($man, $this->type('MATERNITY'), $from, $from->copy()->addDays(5)),
            'paling banyak 3' => fn () => LeaveRequest::file($man, $this->type('MARRIAGE'), $from, $from->copy()->addDays(6)),
            'bukan hari kerja' => fn () => LeaveRequest::file($man, $this->type('SICK'), Carbon::parse('2026-12-05'), Carbon::parse('2026-12-06')),
            'sebelum tanggal mulai' => fn () => LeaveRequest::file($man, $this->type('SICK'), $from, $from->copy()->subDay()),
        ];
        foreach ($cases as $message => $call) {
            try {
                $call();
                $this->fail("harus ditolak: $message");
            } catch (DomainException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }

        LeaveRequest::file($man, $this->type('SICK'), $from, $from);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('Sudah ada pengajuan');
        LeaveRequest::file($man, $this->type('UNPAID'), $from, $from);
    }

    public function test_maternity_counts_calendar_days_and_half_days_count_half(): void
    {
        $woman = Employee::factory()->create(['gender' => 'P']);

        $this->assertSame(90.0, LeaveRequest::countDays($woman, $this->type('MATERNITY'), Carbon::parse('2026-12-07'), Carbon::parse('2027-03-06'), null));
        $this->assertSame(0.5, LeaveRequest::countDays($woman, $this->type('ANNUAL'), Carbon::parse('2026-12-07'), Carbon::parse('2026-12-07'), 'am'));
    }

    public function test_overtime_limits_per_day_and_week_and_the_weight_is_stored(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $employee = Employee::factory()->create();
        $day = Carbon::parse('2026-12-02'); // Rabu

        $one = OvertimeRequest::file($employee, $day, '17:00', '19:00', 'Servis darurat');
        $this->assertSame(2.0, $one->hours);
        $this->assertSame('workday', $one->day_type);
        $this->assertSame(3.5, $one->weighted_hours);

        $this->assertStringContainsString('4 jam sehari', OvertimeRequest::problem($employee, $day, '19:00', '22:00'));
        $this->assertNull(OvertimeRequest::problem($employee, $day, '19:00', '21:00'));

        // Tambah sampai tepat 18 jam seminggu, lalu satu jam lagi melewati batas.
        foreach (['2026-12-01', '2026-11-30', '2026-12-03'] as $other) {
            OvertimeRequest::file($employee, Carbon::parse($other), '17:00', '21:00', 'Proyek');
        }
        OvertimeRequest::file($employee, Carbon::parse('2026-12-04'), '17:00', '21:00', 'Proyek');
        $this->assertStringContainsString('18 jam seminggu', OvertimeRequest::problem($employee, $day, '19:00', '20:00'));
        // Sabtu (libur mingguan): tidak terkena batas 4 jam/18 jam, sampai 11 jam sehari supaya pengali 3x dan 4x tercapai.
        $saturday = Carbon::parse('2026-12-05');
        $this->assertNull(OvertimeRequest::problem($employee, $saturday, '08:00', '19:00'));
        $this->assertStringContainsString('11 jam sehari', OvertimeRequest::problem($employee, $saturday, '08:00', '19:30'));
        $rest = OvertimeRequest::file($employee, $saturday, '08:00', '18:00', 'Instalasi');
        $this->assertSame('rest_day', $rest->day_type);
        $this->assertSame(23.0, $rest->weighted_hours); // 8 x 2 + 1 x 3 + 1 x 4
        $this->assertStringContainsString('setelah jam mulai', OvertimeRequest::problem($employee, $day, '19:00', '18:00'));
        Carbon::setTestNow();
    }

    public function test_attendance_minutes_are_computed_in_the_location_timezone(): void
    {
        $attendance = new Attendance([
            'date' => '2026-12-02', 'timezone' => 'Asia/Makassar', 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00',
            'break_minutes' => 60, 'tolerance_minutes' => 10,
            // 08:25 WITA = 00:25 UTC; pulang 16:30 WITA
            'clock_in_at' => Carbon::parse('2026-12-02 00:25:00', 'UTC'), 'clock_out_at' => Carbon::parse('2026-12-02 08:30:00', 'UTC'),
        ]);
        $attendance->recalculate();

        $this->assertSame(25, $attendance->late_minutes);
        $this->assertSame(30, $attendance->early_leave_minutes);
        $this->assertSame(485 - 60, $attendance->work_minutes);

        $within = new Attendance(['date' => '2026-12-02', 'timezone' => 'Asia/Jakarta', 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00', 'tolerance_minutes' => 10, 'clock_in_at' => Carbon::parse('2026-12-02 01:05:00', 'UTC')]);
        $within->recalculate();
        $this->assertSame(0, $within->late_minutes, '08:05 masih dalam toleransi 10 menit');
    }

    public function test_new_permissions_reach_default_roles_without_touching_existing_choices(): void
    {
        Permission::where('name', 'cuti.setujui-tim')->delete();
        Role::findByName(Access::SDM)->revokePermissionTo('karyawan.lihat');

        Access::sync();

        $this->assertTrue(Role::findByName(Access::MANAJER)->hasPermissionTo('cuti.setujui-tim'));
        $this->assertFalse(Role::findByName(Access::SDM)->hasPermissionTo('karyawan.lihat'), 'pilihan di dashboard tidak ditimpa');
    }
}
