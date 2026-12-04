<?php

namespace Tests\Feature;

use App\Admin\Registry;
use App\Domain\FieldService\FieldServiceServiceProvider;
use App\Domain\FieldService\Models\ServiceReport;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\Employee;
use App\Domain\Site\Models\Inquiry;
use App\Domain\Site\SiteServiceProvider;
use App\Domain\System\SystemServiceProvider;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Isi dasbor domain SDM, Servis lapangan, Situs, dan Sistem: hanya untuk yang berhak, dalam bentuk yang dijanjikan. */
class DashboardHrServiceTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** @var array<string, mixed> */
    private array $providers = [];

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([HrServiceProvider::class, FieldServiceServiceProvider::class, SiteServiceProvider::class, SystemServiceProvider::class] as $class) {
            $this->providers[$class] = $this->app->register($class);
        }
        $this->app['router']->getRoutes()->refreshNameLookups();
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        Registry::flush();
        parent::tearDown();
    }

    /** @return array<string, mixed> */
    private function dashboard(string $provider, User $user): array
    {
        return $this->providers[$provider]->dashboard($user);
    }

    private function staff(string $role): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name]);
    }

    public function test_a_plain_employee_only_gets_the_self_service_kpis(): void
    {
        $worker = $this->staff(Access::KARYAWAN);

        $out = $this->dashboard(HrServiceProvider::class, $worker->user);

        $labels = array_column($out['kpis'], 'label');
        $this->assertContains('Absen hari ini', $labels);
        $this->assertEmpty(array_diff($labels, ['Absen hari ini', 'Saldo cuti tahunan']));
        $this->assertSame('Belum absen', $out['kpis'][0]['value']);
        $this->assertGreaterThanOrEqual(30, min(array_column($out['kpis'], 'priority')));
        $this->assertSame([], $out['charts']);
        $this->assertSame([], $out['tasks']);
    }

    public function test_hr_gets_the_fourteen_day_attendance_chart_and_the_present_today_kpi(): void
    {
        Carbon::setTestNow('2026-12-02 03:00:00');
        $hr = $this->staff(Access::SDM);
        $worker = $this->staff(Access::KARYAWAN);
        foreach (['2026-12-02' => 10, '2026-11-20' => 0] as $date => $late) {
            Attendance::create([
                'employee_id' => $worker->id, 'date' => $date, 'timezone' => 'Asia/Jakarta', 'clock_in_at' => Carbon::parse("$date 08:10", 'Asia/Jakarta')->utc(), 'late_minutes' => $late,
            ]);
        }

        $out = $this->dashboard(HrServiceProvider::class, $hr->user);

        [$chart] = $out['charts'];
        $this->assertSame(['kehadiran-14-hari', 'bar', 'tanggal'], [$chart['key'], $chart['type'], $chart['x']]);
        $this->assertSame(['hadir', 'terlambat'], array_column($chart['series'], 'name'));
        $this->assertCount(14, $chart['data']);
        $this->assertSame(['tanggal' => '20/11', 'hadir' => 1, 'terlambat' => 0], $chart['data'][1]);
        $this->assertSame(['tanggal' => '02/12', 'hadir' => 1, 'terlambat' => 1], $chart['data'][13]);
        $this->assertSame(0, $chart['data'][5]['hadir'], 'hari tanpa data = 0');
        $present = collect($out['kpis'])->firstWhere('label', 'Hadir hari ini');
        $this->assertSame(25, $present['priority']);
        $this->assertSame('1 / 2', $present['value']);
    }

    public function test_users_without_permission_or_employee_get_nothing_from_every_domain(): void
    {
        $nobody = User::factory()->withRole()->create(['is_active' => true]);

        foreach ($this->providers as $provider) {
            $this->assertSame([], $provider->dashboard($nobody));
        }
    }

    public function test_a_technician_only_sees_their_own_reports(): void
    {
        $tech = User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]);
        $mine = ServiceReport::factory()->create(['technician_id' => $tech->id, 'status' => 'progress']);
        ServiceReport::factory()->create(['technician_id' => User::factory()->withRole(Access::TEKNISI)->create()->id]);
        ServiceReport::factory()->create();

        $own = $this->dashboard(FieldServiceServiceProvider::class, $tech);
        $this->assertSame([$mine->dispatch_no], array_column($own['tables'][0]['rows'], 'nomor'));
        $this->assertSame('1', $own['kpis'][0]['value']);
        $this->assertSame(22, $own['kpis'][0]['priority']);
        $this->assertSame(['Laporan servis sedang dikerjakan'], array_column($own['tasks'], 'label'));
        $this->assertCount(6, $own['charts'][0]['data']);

        $admin = User::factory()->withRole(Access::ADMIN_OPERASIONAL)->create(['is_active' => true]);
        $all = $this->dashboard(FieldServiceServiceProvider::class, $admin);
        $this->assertCount(3, $all['tables'][0]['rows']);
        $this->assertSame('3', $all['kpis'][0]['value']);
    }

    public function test_new_inquiries_and_the_audit_trail_appear_only_for_those_allowed(): void
    {
        Inquiry::create(['name' => 'Budi', 'email' => 'budi@example.com', 'topic' => 'other', 'message' => 'Halo', 'status' => 'new']);
        $director = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $this->actingAs($director);
        $director->update(['name' => 'Nama Baru']);

        $site = $this->dashboard(SiteServiceProvider::class, $director);
        $this->assertSame(1, $site['tasks'][0]['count']);

        $log = $this->dashboard(SystemServiceProvider::class, $director)['tables'][0];
        $this->assertSame('Aktivitas terakhir', $log['title']);
        $this->assertNotEmpty($log['rows']);
        $this->assertLessThanOrEqual(5, count($log['rows']));
        $this->assertSame($director->name, $log['rows'][0]['pelaku']);
        $this->assertSame(Activity::latest('id')->first()->created_at->format('d/m/Y H:i'), $log['rows'][0]['waktu']);

        $tech = User::factory()->withRole(Access::TEKNISI)->create(['is_active' => true]);
        $this->assertSame([], $this->dashboard(SiteServiceProvider::class, $tech));
        $this->assertSame([], $this->dashboard(SystemServiceProvider::class, $tech));
    }
}
