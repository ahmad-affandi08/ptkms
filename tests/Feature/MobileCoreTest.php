<?php

namespace Tests\Feature;

use App\Admin\Notifications\Alert;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Mobile\Support\Shell;
use App\Domain\Payroll\Models\Compensation;
use App\Domain\Payroll\Models\PayrollRun;
use App\Domain\Payroll\Support\PayrollCalculator;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\DatabaseNotification;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Aplikasi mobile: beranda, absen, slip gaji, layar Saya, notifikasi, manifest PWA, dan tab menurut hak pengguna. */
class MobileCoreTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    private function user(string $role = Access::KARYAWAN): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $attrs */
    private function employee(User $user, array $attrs = []): Employee
    {
        $employee = Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, 'join_date' => '2024-01-01', 'marital_status' => 'TK', 'dependents' => 0, ...$attrs]);
        Compensation::create(['employee_id' => $employee->id, 'base_salary' => 10_000_000, 'tax_status' => 'TK/0']);

        return $employee;
    }

    private function payrollRun(string $status, int $month): PayrollRun
    {
        $run = PayrollRun::create(['year' => 2026, 'month' => $month, 'title' => "Gaji $month/2026"]);
        PayrollCalculator::calculate($run);
        $run->update(['status' => $status]);

        return $run;
    }

    public function test_the_manifest_is_public_and_points_to_the_mobile_home(): void
    {
        $json = $this->get(route('admin.mobile.manifest'))->assertOk()->assertHeader('Content-Type', 'application/manifest+json')->json();

        $this->assertSame('standalone', $json['display']);
        $this->assertSame(route('admin.mobile.home', absolute: false), $json['start_url']);
        $this->assertCount(3, $json['icons']);
        foreach ($json['icons'] as $icon) {
            $this->assertFileExists(public_path(ltrim((string) parse_url($icon['src'], PHP_URL_PATH), '/')));
        }
    }

    public function test_guests_are_sent_to_login(): void
    {
        foreach (['home', 'absen', 'slip', 'saya', 'notifikasi'] as $name) {
            $this->get(route("admin.mobile.$name"))->assertRedirect();
        }
    }

    public function test_the_home_screen_shows_attendance_and_shortcuts_for_an_employee(): void
    {
        $user = $this->user();
        $this->employee($user, ['attendance_mode' => 'field']);

        $this->actingAs($user)->get(route('admin.mobile.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/home')
            ->where('attendance.state', 'in')->where('attendance.url', route('admin.mobile.absen'))
            ->where('actions', fn ($a) => collect($a)->pluck('key')->contains('slip'))
            ->where('mobile.tabs', fn ($tabs) => collect($tabs)->pluck('key')->all() === ['home', 'absen', 'ajuan', 'saya'] || collect($tabs)->pluck('key')->contains('absen')));
    }

    public function test_a_user_without_an_employee_record_gets_a_home_without_attendance_or_self_service(): void
    {
        $user = $this->user(Access::ADMIN_SISTEM);

        $this->actingAs($user)->get(route('admin.mobile.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('attendance', null)->where('actions', [])
            ->where('mobile.tabs', fn ($tabs) => collect($tabs)->pluck('key')->all() === ['home', 'saya']));
        $this->actingAs($user)->get(route('admin.mobile.absen'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.mobile.slip'))->assertForbidden();
    }

    public function test_tabs_follow_permissions_and_employee_status(): void
    {
        $tech = $this->user(Access::TEKNISI);
        $this->employee($tech);
        $keys = fn (User $u) => collect(Shell::tabs($u))->pluck('key')->all();

        $this->assertContains('absen', $keys($tech));
        $this->assertNotContains('absen', $keys($this->user(Access::ADMIN_SISTEM)));

        $exempt = $this->user();
        $this->employee($exempt, ['attendance_mode' => 'exempt']);
        $this->assertNotContains('absen', $keys($exempt));
        $this->assertContains('ajuan', $keys($exempt));
    }

    public function test_the_attendance_screen_carries_the_office_point_for_office_staff_only(): void
    {
        $location = WorkLocation::create(['name' => 'Kantor Pusat', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 120, 'timezone' => 'Asia/Jakarta', 'is_active' => true]);
        $office = $this->user();
        $this->employee($office, ['attendance_mode' => 'office', 'work_location_id' => $location->id]);
        $field = $this->user();
        $this->employee($field, ['attendance_mode' => 'field']);
        $exempt = $this->user();
        $this->employee($exempt, ['attendance_mode' => 'exempt']);

        $this->actingAs($office)->get(route('admin.mobile.absen'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/absen')->where('point.name', 'Kantor Pusat')->where('point.radius_m', 120)
            ->where('urls.clock_in', route('admin.hr.my-attendance.clock-in'))->where('noLocation', false));
        $this->actingAs($field)->get(route('admin.mobile.absen'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('point', null));
        $this->actingAs($exempt)->get(route('admin.mobile.absen'))->assertForbidden();
    }

    public function test_an_employee_without_a_work_location_is_told_so_instead_of_getting_a_dead_button(): void
    {
        $user = $this->user();
        $this->employee($user, ['attendance_mode' => 'office', 'work_location_id' => null]);

        $this->actingAs($user)->get(route('admin.mobile.absen'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('noLocation', true)->where('point', null));
    }

    public function test_the_payslip_screen_shows_only_the_own_published_slips(): void
    {
        $me = $this->user();
        $mine = $this->employee($me, ['full_name' => 'Sari']);
        $other = $this->employee($this->user(), ['full_name' => 'Orang Lain']);
        $march = $this->payrollRun('approved', 3);
        $april = $this->payrollRun('calculated', 4); // belum disetujui: tidak boleh terlihat
        $slip = fn (PayrollRun $r, Employee $e) => $r->payslips()->where('employee_id', $e->id)->firstOrFail();

        $this->actingAs($me)->get(route('admin.mobile.slip'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/slip')->where('slip.employee_name', 'Sari')->where('slip.period', 'Maret 2026')
            ->where('slip.pdf', route('admin.payroll.payslips.pdf', [$slip($march, $mine), 'download' => 1]))
            ->has('months', 1)->where('months.0.active', true));
        $this->actingAs($me)->get(route('admin.mobile.slip', $slip($march, $mine)->id))->assertOk();
        $this->actingAs($me)->get(route('admin.mobile.slip', $slip($april, $mine)->id))->assertNotFound();
        $this->actingAs($me)->get(route('admin.mobile.slip', $slip($march, $other)->id))->assertNotFound();
    }

    public function test_an_employee_with_no_published_slip_gets_an_empty_state(): void
    {
        $me = $this->user();
        $this->employee($me);

        $this->actingAs($me)->get(route('admin.mobile.slip'))->assertOk()->assertInertia(fn (Assert $page) => $page->where('slip', null)->where('months', []));
    }

    public function test_the_saya_screen_and_notifications_work_and_mark_as_read(): void
    {
        $me = $this->user();
        $this->employee($me, ['job_title' => 'Teknisi Biomedis']);
        $me->notify(new Alert('Servis baru', 'Laporan SRV-1 ditugaskan.', '/admin/service-reports/1'));

        $this->actingAs($me)->get(route('admin.mobile.saya'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/saya')->where('employee.job_title', 'Teknisi Biomedis')->where('mobile.unread', 1)->where('slip_url', route('admin.mobile.slip')));
        $this->actingAs($me)->get(route('admin.mobile.notifikasi'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/notifikasi')->where('items.0.title', 'Servis baru')->where('items.0.unread', true));

        $this->actingAs($me)->post(route('admin.mobile.notifikasi.read'))->assertRedirect();
        $this->assertSame(0, $me->unreadNotifications()->count());
        $this->assertSame(1, DatabaseNotification::count());
    }

    public function test_work_tabs_follow_permissions_and_never_exceed_five(): void
    {
        $keys = fn (User $u) => collect(Shell::tabs($u))->pluck('key')->all();

        $manager = $this->user(Access::MANAJER);
        $this->employee($manager);
        $this->assertSame(['home', 'persetujuan', 'absen', 'ajuan', 'saya'], $keys($manager), 'Manajer: Pengajuan sendiri di tab, Prospek tim lewat Beranda');
        $this->actingAs($manager)->get(route('admin.mobile.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('actions', fn ($a) => collect($a)->pluck('key')->contains('prospek')));

        $warehouse = $this->user(Access::GUDANG);
        $this->employee($warehouse);
        $this->assertSame(['home', 'gudang', 'absen', 'ajuan', 'saya'], $keys($warehouse));

        // Direktur memegang semuanya: Beranda, Absen, dan Saya tetap, dua sisanya menurut prioritas; sisanya lewat jalan pintas Beranda.
        $director = $this->user(Access::DIREKTUR);
        $this->employee($director);
        $tabs = $keys($director);
        $this->assertLessThanOrEqual(5, count($tabs));
        $this->assertSame(['home', 'persetujuan', 'absen', 'prospek', 'saya'], $tabs, 'Absen tetap di tengah; Direktur tidak mendapat menu Servis dan Gudang');
        $this->assertSame(['home', 'absen', 'saya'], array_values(array_intersect($tabs, ['home', 'absen', 'saya'])));

        $this->actingAs($director)->get(route('admin.mobile.home'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('actions', fn ($a) => collect($a)->pluck('key')->contains('persetujuan') && ! collect($a)->pluck('key')->contains('gudang')));
    }
}
