<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\ShiftAssignment;
use App\Domain\Hr\Models\WorkSchedule;
use App\Domain\Hr\Support\Recap;
use App\Domain\Hr\Support\Workdays;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Jadwal shift per tanggal: menimpa jadwal tetap untuk hari kerja, tipe hari lembur, rekap, dan pemberitahuan ke karyawan. */
class ShiftRosterTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(HrServiceProvider::class);
        $this->withoutVite();
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        Carbon::setTestNow('2026-12-15 10:00:00'); // Selasa
    }

    private function staff(string $role): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, 'join_date' => '2024-01-01']);
    }

    private function night(): WorkSchedule
    {
        return WorkSchedule::create(['name' => 'Shift Sore', 'work_days' => [1, 2, 3, 4, 5, 6, 7], 'start_time' => '14:00', 'end_time' => '22:00', 'break_minutes' => 60, 'late_tolerance_minutes' => 5]);
    }

    public function test_an_assigned_shift_overrides_the_fixed_schedule_for_that_day_only(): void
    {
        $e = $this->staff(Access::KARYAWAN);
        $shift = $this->night();
        ShiftAssignment::create(['employee_id' => $e->id, 'date' => '2026-12-19', 'work_schedule_id' => $shift->id]); // Sabtu
        ShiftAssignment::create(['employee_id' => $e->id, 'date' => '2026-12-21', 'work_schedule_id' => null]);        // Senin libur
        Holiday::create(['date' => '2026-12-25', 'name' => 'Natal', 'type' => 'national']);
        ShiftAssignment::create(['employee_id' => $e->id, 'date' => '2026-12-25', 'work_schedule_id' => $shift->id]);
        $holidays = Holiday::between(Carbon::parse('2026-12-14'), Carbon::parse('2026-12-27'));
        $e = $e->fresh();

        $this->assertTrue(Workdays::isWorkdayFor($e, Carbon::parse('2026-12-19'), $holidays), 'Sabtu bersift = hari kerja');
        $this->assertSame('workday', Workdays::dayTypeFor($e, Carbon::parse('2026-12-19')));
        $this->assertFalse(Workdays::isWorkdayFor($e, Carbon::parse('2026-12-21'), $holidays), 'Senin libur shift');
        $this->assertSame('rest_day', Workdays::dayTypeFor($e, Carbon::parse('2026-12-21')));
        $this->assertSame('holiday', Workdays::dayTypeFor($e, Carbon::parse('2026-12-25')), 'libur nasional tetap menang untuk tipe hari');
        $this->assertTrue(Workdays::isWorkdayFor($e, Carbon::parse('2026-12-22'), $holidays), 'tanpa penugasan: jadwal tetap');
        $this->assertSame('14:00:00', $e->scheduleOn(Carbon::parse('2026-12-19'))->start_time);
        $this->assertSame($e->workSchedule()->id, $e->scheduleOn(Carbon::parse('2026-12-22'))->id);
    }

    public function test_the_monthly_recap_follows_the_roster(): void
    {
        $plain = $this->staff(Access::KARYAWAN);
        $rostered = $this->staff(Access::KARYAWAN);
        $shift = $this->night();
        ShiftAssignment::create(['employee_id' => $rostered->id, 'date' => '2026-12-14', 'work_schedule_id' => null]);
        ShiftAssignment::create(['employee_id' => $rostered->id, 'date' => '2026-12-19', 'work_schedule_id' => $shift->id]);
        ShiftAssignment::create(['employee_id' => $rostered->id, 'date' => '2026-12-20', 'work_schedule_id' => $shift->id]);

        $rows = collect(Recap::month(Carbon::parse('2026-12-01'), [$plain->id, $rostered->id]))->keyBy(fn ($r) => $r['employee']->id);

        $this->assertSame($rows[$plain->id]['workdays'] - 1 + 2, $rows[$rostered->id]['workdays']);
    }

    public function test_hr_saves_a_week_and_only_changed_employees_are_told(): void
    {
        $hr = $this->staff(Access::SDM);
        $a = $this->staff(Access::KARYAWAN);
        $b = $this->staff(Access::KARYAWAN);
        $shift = $this->night();
        $save = fn (array $cells) => $this->actingAs($hr->user)->put(route('admin.hr.shift-roster.update'), ['week' => '2026-12-17', 'cells' => $cells]); // Kamis → pekan 14–20 Des

        $save([$a->id => ['2026-12-16' => (string) $shift->id, '2026-12-20' => 'off'], $b->id => ['2026-12-16' => '']])->assertSessionHas('success');
        $this->assertSame(2, ShiftAssignment::where('employee_id', $a->id)->count());
        $this->assertTrue(ShiftAssignment::where('employee_id', $a->id)->whereDate('date', '2026-12-20')->firstOrFail()->isOff());
        $this->assertCount(1, $a->user->fresh()->notifications);
        $this->assertCount(0, $b->user->fresh()->notifications);

        $save([$a->id => ['2026-12-16' => (string) $shift->id]]); // tidak berubah
        $this->assertCount(1, $a->user->fresh()->notifications);

        $save([$a->id => ['2026-12-16' => '', '2026-12-30' => 'off']]); // kosong menghapus; tanggal di luar pekan diabaikan
        $this->assertSame(1, ShiftAssignment::where('employee_id', $a->id)->count());
        $this->assertSame(0, ShiftAssignment::whereDate('date', '2026-12-30')->count());

        $save([$a->id => ['2026-12-16' => '99999']])->assertStatus(422);
    }

    public function test_only_attendance_managers_open_the_roster_and_employees_see_their_own_days(): void
    {
        $hr = $this->staff(Access::SDM);
        $me = $this->staff(Access::KARYAWAN);
        $shift = $this->night();
        ShiftAssignment::create(['employee_id' => $me->id, 'date' => '2026-12-16', 'work_schedule_id' => $shift->id]);
        ShiftAssignment::create(['employee_id' => $me->id, 'date' => '2026-12-17', 'work_schedule_id' => null]);

        $this->actingAs($me->user)->get(route('admin.hr.shift-roster.index'))->assertForbidden();
        $this->actingAs($hr->user)->get(route('admin.hr.shift-roster.index', ['week' => '2026-12-16']))->assertOk()
            ->assertInertia(fn ($p) => $p->where('week', '2026-12-14')->has('days', 7)->has('employees'));

        $this->actingAs($me->user)->get(route('admin.mobile.jadwal'))->assertOk()->assertInertia(fn ($p) => $p->has('days', 14)
            ->where('days.0.today', true)->where('days.1.hours', '14:00 – 22:00')->where('days.1.assigned', true)->where('days.2.state', 'off')->where('days.2.hours', null));
    }
}
