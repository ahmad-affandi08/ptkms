<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Department;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Models\WorkSchedule;
use App\Domain\Hr\Support\Clock;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Layar admin SDM (Inertia): halaman terbuka, izin, pembatasan baris, dan aksi tiap resource. */
class HrScreensTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(HrServiceProvider::class);
        $this->withoutVite(); // halaman baru belum ada di manifest build (koordinator yang membangun)
        // Provider yang didaftarkan setelah boot: tabel nama rute harus disegarkan agar route('admin.hr....') ditemukan.
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role = '', array $attributes = [], string ...$permissions): Employee
    {
        $user = User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function attendance(Employee $employee, string $date = '2026-12-01'): Attendance
    {
        return Attendance::create([
            'employee_id' => $employee->id, 'date' => $date, 'timezone' => 'Asia/Jakarta', 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00',
            'clock_in_at' => Carbon::parse("$date 08:10", 'Asia/Jakarta')->utc(), 'clock_out_at' => Carbon::parse("$date 17:00", 'Asia/Jakarta')->utc(), 'late_minutes' => 10, 'work_minutes' => 470,
        ]);
    }

    public function test_every_screen_renders_for_hr_with_its_inertia_component(): void
    {
        Carbon::setTestNow('2026-12-02 03:00:00');
        $hr = $this->staff(Access::SDM, ['attendance_mode' => 'field']);
        $worker = $this->staff(Access::KARYAWAN);
        $attendance = $this->attendance($worker);
        $leave = LeaveRequest::file($worker, LeaveType::where('code', 'SICK')->firstOrFail(), Carbon::parse('2026-12-03'), Carbon::parse('2026-12-03'));
        $this->actingAs($hr->user);

        $pages = [
            [route('admin.hr.employees.index'), 'admin/hr/employees/index'],
            [route('admin.hr.employees.create'), 'admin/hr/employees/form'],
            [route('admin.hr.employees.show', $worker), 'admin/hr/employees/show'],
            [route('admin.hr.employees.edit', $worker), 'admin/hr/employees/form'],
            [route('admin.hr.departments.index'), 'admin/hr/departments/index'],
            [route('admin.hr.work-locations.index'), 'admin/hr/work-locations/index'],
            [route('admin.hr.work-schedules.index'), 'admin/hr/work-schedules/index'],
            [route('admin.hr.holidays.index'), 'admin/hr/holidays/index'],
            [route('admin.hr.leave-types.index'), 'admin/hr/leave-types/index'],
            [route('admin.hr.settings.edit'), 'admin/hr/settings'],
            [route('admin.hr.leave-requests.index'), 'admin/hr/leave-requests/index'],
            [route('admin.hr.leave-requests.create'), 'admin/hr/leave-requests/create'],
            [route('admin.hr.leave-requests.show', $leave), 'admin/hr/leave-requests/show'],
            [route('admin.hr.overtime-requests.index'), 'admin/hr/overtime-requests/index'],
            [route('admin.hr.overtime-requests.create'), 'admin/hr/overtime-requests/create'],
            [route('admin.hr.attendances.index'), 'admin/hr/attendances/index'],
            [route('admin.hr.attendances.show', $attendance), 'admin/hr/attendances/show'],
            [route('admin.hr.attendance-corrections.index'), 'admin/hr/attendance-corrections/index'],
            [route('admin.hr.attendance-corrections.create'), 'admin/hr/attendance-corrections/create'],
            [route('admin.hr.my-attendance.index'), 'admin/hr/my-attendance/index'],
            [route('admin.hr.attendance-recap.index'), 'admin/hr/attendance-recap'],
            [route('admin.hr.leave-balances.index'), 'admin/hr/leave-balances'],
        ];
        foreach ($pages as [$url, $component]) {
            $this->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page->component($component));
        }
        Carbon::setTestNow();
    }

    public function test_the_menu_follows_who_you_are(): void
    {
        $groups = fn () => collect($this->get(route('admin.dashboard'))->viewData('page')['props']['admin']['nav'])->mapWithKeys(fn ($g) => [$g['group'] => collect($g['items'])->pluck('label')->all()])->all();

        $this->actingAs($this->staff(Access::KARYAWAN)->user);
        $this->assertSame(['SDM' => ['Absen Saya', 'Riwayat Absensi', 'Koreksi Absen', 'Cuti & Izin', 'Saldo Cuti', 'Lembur', 'Perjalanan Dinas', 'Klaim Biaya', 'Pinjaman Karyawan'], 'Penggajian' => ['Slip Gaji Saya'], 'Sistem' => ['Pusat Bantuan']], $groups());

        $this->actingAs($this->staff(Access::KARYAWAN, ['attendance_mode' => 'exempt'])->user);
        $this->assertNotContains('Absen Saya', $groups()['SDM']);

        $this->actingAs(User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]));
        $this->assertSame(['Sistem' => ['Pusat Bantuan']], $groups(), 'akun tanpa data karyawan dan tanpa izin tidak melihat menu SDM');

        $this->actingAs($this->staff(Access::SDM)->user);
        $all = $groups();
        $this->assertContains('Karyawan', $all['SDM']);
        $this->assertContains('Rekap Absensi', $all['SDM']);
        $this->assertSame(['Departemen', 'Lokasi Kerja', 'Jadwal Kerja', 'Hari Libur', 'Jenis Cuti', 'Aturan Cuti & Absensi', 'Aturan Perjalanan Dinas'], $all['Pengaturan SDM']);

        $this->actingAs($this->staff(Access::MANAJER)->user);
        $this->assertNotContains('Karyawan', $groups()['SDM']);
        $this->assertArrayNotHasKey('Pengaturan SDM', $groups());
    }

    public function test_master_data_screens_need_the_settings_permission(): void
    {
        $this->actingAs($this->staff(Access::KARYAWAN)->user);
        $department = Department::create(['name' => 'Teknis']);

        foreach (['departments', 'work-locations', 'work-schedules', 'holidays', 'leave-types'] as $slug) {
            $this->get(route("admin.hr.$slug.index"))->assertForbidden();
            $this->post(route("admin.hr.$slug.store"), ['name' => 'X'])->assertForbidden();
        }
        $this->get(route('admin.hr.settings.edit'))->assertForbidden();
        $this->put(route('admin.hr.settings.update'), [])->assertForbidden();
        $this->put(route('admin.hr.departments.update', $department), ['name' => 'Ubah'])->assertForbidden();
        $this->delete(route('admin.hr.departments.destroy', $department))->assertForbidden();
        $this->post(route('admin.hr.holidays.paste'), ['list' => '2027-01-01; X'])->assertForbidden();
    }

    public function test_departments_are_unique_and_only_deleted_while_empty(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);

        $this->post(route('admin.hr.departments.store'), ['name' => 'Teknis', 'code' => 'TEK'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.departments.store'), ['name' => 'Teknis'])->assertSessionHasErrors('name');
        $department = Department::where('name', 'Teknis')->firstOrFail();

        $this->put(route('admin.hr.departments.update', $department), ['name' => 'Teknis', 'code' => 'TK'])->assertSessionHasNoErrors();
        $this->assertSame('TK', $department->fresh()->code);

        Employee::factory()->create(['department_id' => $department->id]);
        $this->delete(route('admin.hr.departments.destroy', $department))->assertSessionHas('error');
        $this->assertTrue($department->exists());

        $empty = Department::create(['name' => 'Kosong']);
        $this->delete(route('admin.hr.departments.destroy', $empty))->assertSessionHas('success');
        $this->assertFalse(Department::whereKey($empty->id)->exists());
    }

    public function test_a_work_schedule_validates_days_and_times_and_keeps_a_single_default(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $valid = ['name' => 'Shift Pagi', 'work_days' => ['1', '2', '3', '4', '5', '6'], 'start_time' => '07:00', 'end_time' => '14:00', 'break_minutes' => 30, 'late_tolerance_minutes' => 5, 'is_default' => true];

        $this->post(route('admin.hr.work-schedules.store'), [...$valid, 'work_days' => [], 'end_time' => '06:00'])->assertSessionHasErrors(['work_days', 'end_time']);
        $this->post(route('admin.hr.work-schedules.store'), $valid)->assertSessionHasNoErrors();

        $schedule = WorkSchedule::where('name', 'Shift Pagi')->firstOrFail();
        $this->assertSame([1, 2, 3, 4, 5, 6], $schedule->work_days);
        $this->assertSame(1, WorkSchedule::where('is_default', true)->count());

        Employee::factory()->create(['work_schedule_id' => $schedule->id]);
        $this->delete(route('admin.hr.work-schedules.destroy', $schedule))->assertSessionHas('error');
    }

    public function test_leave_types_protect_the_annual_type(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();

        $this->put(route('admin.hr.leave-types.update', $annual), ['name' => $annual->name, 'code' => 'LAIN', 'is_paid' => true, 'uses_balance' => true, 'is_active' => true])->assertSessionHasNoErrors();
        $this->assertSame('ANNUAL', $annual->fresh()->code, 'kode dipakai aturan saldo dan tidak boleh berubah');
        $this->delete(route('admin.hr.leave-types.destroy', $annual))->assertSessionHas('error');

        $this->post(route('admin.hr.leave-types.store'), ['name' => 'Cuti Haji', 'code' => 'HAJI', 'max_days' => 40, 'is_paid' => true, 'is_active' => true])->assertSessionHasNoErrors();
        $haji = LeaveType::where('code', 'HAJI')->firstOrFail();
        $this->delete(route('admin.hr.leave-types.destroy', $haji))->assertSessionHas('success');

        $this->post(route('admin.hr.leave-types.store'), ['name' => 'Cuti Haji', 'code' => 'ANNUAL'])->assertSessionHasErrors('code');
    }

    public function test_holidays_can_be_edited_filled_and_deducted_by_those_allowed(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);

        $this->post(route('admin.hr.holidays.store'), ['date' => '2026-12-24', 'name' => 'Cuti Bersama Natal', 'type' => 'collective'])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.holidays.store'), ['date' => '2026-12-24', 'name' => 'Dobel', 'type' => 'national'])->assertSessionHasErrors('date');
        $holiday = Holiday::firstOrFail();
        $this->put(route('admin.hr.holidays.update', $holiday), ['date' => '2026-12-24', 'name' => 'Cuti Bersama Natal 2026', 'type' => 'collective'])->assertSessionHasNoErrors();
        $this->assertSame('Cuti Bersama Natal 2026', $holiday->fresh()->name);

        $this->post(route('admin.hr.holidays.fixed'), ['year' => 2027])->assertSessionHas('success');
        $this->assertTrue(Holiday::whereDate('date', '2027-08-17')->exists());
        $this->post(route('admin.hr.holidays.fixed'), ['year' => 2027]);
        $this->assertSame(1, Holiday::whereDate('date', '2027-08-17')->count(), 'aman diulang');

        $this->get(route('admin.hr.holidays.index'))->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->firstWhere('id', $holiday->id)['deduct_url'] !== null));
        $this->post(route('admin.hr.holidays.deduct', $holiday))->assertSessionHas('success');
        $this->post(route('admin.hr.holidays.deduct', Holiday::whereDate('date', '2027-08-17')->firstOrFail()))->assertSessionHas('error');

        // Pemegang izin pengaturan tanpa izin cuti tidak boleh memotong cuti.
        $this->actingAs($this->staff('', [], 'sdm.pengaturan')->user);
        $this->post(route('admin.hr.holidays.deduct', $holiday))->assertForbidden();
        $this->get(route('admin.hr.holidays.index'))->assertInertia(fn (Assert $page) => $page->where('table.data', fn ($rows) => collect($rows)->firstWhere('id', $holiday->id)['deduct_url'] === null));
    }

    public function test_hr_settings_are_validated_and_saved(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        $values = ['annual_days' => 14, 'leave_expiry_months' => 0, 'require_selfie' => false, 'max_accuracy_m' => 150, 'attendance_start' => '2026-12-01', 'correction_window_days' => 10, 'overtime_back_days' => 3];

        $this->put(route('admin.hr.settings.update'), [...$values, 'annual_days' => 11])->assertSessionHasErrors('annual_days');
        $this->put(route('admin.hr.settings.update'), $values)->assertSessionHas('success');

        $this->assertSame(14, Setting::get('hr')['annual_days']);
        $this->get(route('admin.hr.settings.edit'))->assertInertia(fn (Assert $page) => $page->where('values.annual_days', 14)->where('values.require_selfie', false)->where('values.attendance_start', '2026-12-01'));
    }

    public function test_leave_balances_are_personal_and_only_hr_adjusts_them(): void
    {
        Carbon::setTestNow('2026-12-02');
        $worker = $this->staff(Access::KARYAWAN, ['join_date' => '2024-12-01']);
        $other = $this->staff(Access::KARYAWAN, ['join_date' => '2024-12-01']);
        $hr = $this->staff(Access::SDM);

        $this->actingAs($worker->user)->get(route('admin.hr.leave-balances.index', ['employee' => $other->id]))->assertInertia(fn (Assert $page) => $page
            ->where('employee.id', $worker->id)->where('isHr', false)->where('employees', null));
        $this->post(route('admin.hr.leave-balances.adjust'), ['employee_id' => $worker->id, 'days' => 5, 'effective_date' => '2026-12-02', 'note' => 'Curang'])->assertForbidden();

        $this->actingAs($hr->user)->get(route('admin.hr.leave-balances.index', ['employee' => $other->id]))->assertInertia(fn (Assert $page) => $page->where('employee.id', $other->id)->where('isHr', true));
        $this->post(route('admin.hr.leave-balances.adjust'), ['employee_id' => $other->id, 'days' => 0, 'effective_date' => '2026-12-02', 'note' => 'x'])->assertSessionHasErrors('days');
        $this->post(route('admin.hr.leave-balances.adjust'), ['employee_id' => $other->id, 'days' => -2, 'effective_date' => '2026-12-02', 'expires_on' => '2027-01-01', 'note' => 'Cuti bersama'])->assertSessionHas('success');

        $entry = LeaveBalance::where('employee_id', $other->id)->where('kind', 'adjustment')->firstOrFail();
        $this->assertSame(-2.0, $entry->days);
        $this->assertNull($entry->expires_on, 'tanggal hangus hanya berlaku untuk penambahan');
        Carbon::setTestNow();
    }

    public function test_contracts_update_the_employee_and_documents_are_private_files(): void
    {
        Storage::fake('local');
        $hr = $this->staff(Access::SDM);
        $employee = $this->staff(Access::KARYAWAN, ['employment_status' => 'probation']);
        $this->actingAs($hr->user);

        $this->post(route('admin.hr.employees.contracts.store', $employee), ['type' => 'pkwt', 'start_date' => '2026-01-01'])->assertSessionHasErrors('end_date');
        $this->post(route('admin.hr.employees.contracts.store', $employee), ['type' => 'pkwt', 'number' => 'PKWT-01', 'start_date' => '2026-01-01', 'end_date' => '2026-12-31'])->assertSessionHasNoErrors();
        $contract = $employee->contracts()->firstOrFail();
        $this->assertSame('pkwt', $employee->fresh()->employment_status);
        $this->assertSame('2026-12-31', $employee->fresh()->contract_end_date->toDateString());

        $this->put(route('admin.hr.contracts.update', $contract), ['type' => 'pkwtt', 'start_date' => '2026-01-01'])->assertSessionHasNoErrors();
        $this->assertSame('pkwtt', $employee->fresh()->employment_status);
        $this->delete(route('admin.hr.contracts.destroy', $contract))->assertSessionHas('success');

        $this->put(route('admin.hr.employees.update', $employee), [
            'full_name' => $employee->full_name, 'gender' => 'P', 'employment_status' => 'pkwtt', 'attendance_mode' => 'field', 'status' => 'active', 'employee_no' => '',
            'documents' => [UploadedFile::fake()->create('ktp.pdf', 50, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->assertNotSame('', $employee->fresh()->employee_no, 'nomor induk dipertahankan bila dikosongkan');

        $media = $employee->fresh()->getFirstMedia('documents');
        $this->assertNotNull($media);
        $this->get(route('admin.hr.employees.documents.show', [$employee, $media->id]))->assertOk();
        $this->actingAs($employee->user)->get(route('admin.hr.employees.documents.show', [$employee, $media->id]))->assertForbidden();
        $this->actingAs($hr->user)->delete(route('admin.hr.employees.documents.destroy', [$employee, $media->id]))->assertSessionHas('success');
        $this->assertNull($employee->fresh()->getFirstMedia('documents'));
    }

    public function test_the_employee_list_opens_on_active_staff_and_can_show_everyone(): void
    {
        $hr = $this->staff(Access::SDM, ['full_name' => 'Aktif Satu']);
        $this->staff('', ['full_name' => 'Sudah Pergi', 'status' => 'resigned']);
        $this->actingAs($hr->user);
        $names = fn ($rows) => collect($rows)->pluck('full_name')->all();

        $this->get(route('admin.hr.employees.index'))->assertInertia(fn (Assert $page) => $page->where('table.query.filters.status', 'active')->where('table.data', fn ($rows) => $names($rows) === ['Aktif Satu']));
        $this->get(route('admin.hr.employees.index', ['filters' => ['status' => 'all']]))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 2));
        $this->get(route('admin.hr.employees.index', ['filters' => ['status' => 'resigned'], 'search' => 'Pergi']))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
    }

    public function test_attendance_history_is_scoped_and_photos_follow_the_scope(): void
    {
        Storage::fake('local');
        Carbon::setTestNow('2026-12-02 01:00:00');
        $boss = $this->staff(Access::MANAJER);
        $mine = $this->staff('', ['manager_id' => $boss->id, 'attendance_mode' => 'field']);
        $other = $this->staff('', ['attendance_mode' => 'field']);
        $photo = UploadedFile::fake()->image('selfie.jpg', 400, 300)->get();
        Clock::in($mine, -6.2, 106.8, 10, $photo);
        Clock::in($other, -6.2, 106.8, 10, $photo);
        $theirs = Attendance::where('employee_id', $other->id)->firstOrFail();
        $ours = Attendance::where('employee_id', $mine->id)->firstOrFail();

        $this->actingAs($boss->user)->get(route('admin.hr.attendances.index'))->assertInertia(fn (Assert $page) => $page
            ->where('table.meta.total', 1)->where('showEmployee', true)->where('table.data.0.employee', $mine->full_name));
        $this->get(route('admin.hr.attendances.show', $ours))->assertOk()->assertInertia(fn (Assert $page) => $page->whereNot('attendance.in.photo', null));
        $this->get(route('admin.hr.attendances.photo', [$ours, 'in_photo']))->assertOk();
        $this->get(route('admin.hr.attendances.photo', [$ours, 'bukan_foto']))->assertNotFound();
        $this->get(route('admin.hr.attendances.show', $theirs))->assertNotFound();
        $this->get(route('admin.hr.attendances.photo', [$theirs, 'in_photo']))->assertNotFound();

        // Karyawan biasa hanya melihat dirinya, tanpa kolom karyawan.
        $this->actingAs($other->user)->get(route('admin.hr.attendances.index'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1)->where('showEmployee', false));
        $this->get(route('admin.hr.attendances.show', $ours))->assertNotFound();
        Carbon::setTestNow();
    }

    public function test_the_attendance_filters_narrow_the_list(): void
    {
        $hr = $this->staff(Access::SDM);
        $worker = $this->staff(Access::KARYAWAN);
        $this->attendance($worker, '2026-12-01');
        Attendance::create(['employee_id' => $worker->id, 'date' => '2026-12-02', 'timezone' => 'Asia/Jakarta', 'clock_in_at' => Carbon::parse('2026-12-02 01:00', 'UTC')]);
        $this->actingAs($hr->user);
        $total = fn (array $query) => $this->get(route('admin.hr.attendances.index', $query))->viewData('page')['props']['table']['meta']['total'];

        $this->assertSame(2, $total([]));
        $this->assertSame(1, $total(['filters' => ['no_checkout' => 'yes']]));
        $this->assertSame(1, $total(['filters' => ['late' => 'yes']]));
        $this->assertSame(1, $total(['filters' => ['date_from' => '2026-12-02']]));
        $this->assertSame(2, $total(['filters' => ['employee_id' => $worker->id]]));
    }

    public function test_corrections_follow_the_window_and_only_the_owner_cancels(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $hr = $this->staff(Access::SDM);
        $worker = $this->staff(Access::KARYAWAN);
        $this->actingAs($worker->user);

        $this->post(route('admin.hr.attendance-corrections.store'), ['date' => '2026-11-01', 'clock_in' => '08:00', 'reason' => 'Lupa'])->assertSessionHasErrors('date');
        $this->post(route('admin.hr.attendance-corrections.store'), ['date' => '2026-12-21', 'clock_in' => '08:00', 'reason' => 'Besok'])->assertSessionHasErrors('date');
        $this->post(route('admin.hr.attendance-corrections.store'), ['date' => '2026-12-18', 'reason' => 'Tanpa jam'])->assertSessionHasErrors(['clock_in', 'clock_out']);
        $this->post(route('admin.hr.attendance-corrections.store'), ['employee_id' => $hr->id, 'date' => '2026-12-18', 'clock_in' => '08:00', 'reason' => 'Atas nama lain'])->assertSessionHasErrors('employee_id');
        $this->post(route('admin.hr.attendance-corrections.store'), ['date' => '2026-12-18', 'clock_in' => '08:00', 'clock_out' => '17:00', 'reason' => 'HP mati'])->assertSessionHasNoErrors();
        $correction = AttendanceCorrection::firstOrFail();
        $this->assertCount(1, $hr->user->notifications, 'SDM diberi tahu');

        $this->actingAs($hr->user)->post(route('admin.hr.attendance-corrections.cancel', $correction))->assertForbidden();
        $this->actingAs($worker->user)->post(route('admin.hr.attendance-corrections.cancel', $correction))->assertSessionHas('success');
        $this->assertSame('cancelled', $correction->fresh()->status);
        $this->post(route('admin.hr.attendance-corrections.cancel', $correction))->assertSessionHas('error');

        // SDM boleh mengajukan atas nama karyawan dan tanpa batas hari.
        $this->actingAs($hr->user)->post(route('admin.hr.attendance-corrections.store'), ['employee_id' => $worker->id, 'date' => '2026-11-01', 'clock_in' => '08:00', 'reason' => 'Rekap'])->assertSessionHasNoErrors();
        $this->assertSame(1, AttendanceCorrection::where('employee_id', $worker->id)->where('status', 'pending')->count());

        // Daftar membuka yang menunggu; "Semua status" menampilkan seluruhnya.
        $this->get(route('admin.hr.attendance-corrections.index'))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 1));
        $this->get(route('admin.hr.attendance-corrections.index', ['filters' => ['status' => 'all']]))->assertInertia(fn (Assert $page) => $page->where('table.meta.total', 2));
        Carbon::setTestNow();
    }

    public function test_overtime_can_be_cancelled_by_its_owner_and_rejected_with_a_reason(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $boss = $this->staff(Access::MANAJER);
        $worker = $this->staff('', ['manager_id' => $boss->id]);
        $request = OvertimeRequest::file($worker, Carbon::parse('2026-12-02'), '17:00', '19:00', 'Servis');

        $this->actingAs($boss->user)->post(route('admin.hr.overtime-requests.reject', $request), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.hr.overtime-requests.cancel', $request))->assertSessionHas('error');
        $this->actingAs($worker->user)->post(route('admin.hr.overtime-requests.cancel', $request))->assertSessionHas('success');
        $this->assertSame('cancelled', $request->fresh()->status);

        $second = OvertimeRequest::file($worker, Carbon::parse('2026-12-02'), '19:00', '20:00', 'Lagi');
        $this->actingAs($boss->user)->post(route('admin.hr.overtime-requests.reject', $second), ['note' => 'Tidak perlu'])->assertSessionHas('success');
        $this->assertSame('rejected', $second->fresh()->status);
        Carbon::setTestNow();
    }

    public function test_self_service_needs_an_active_employee_and_exempt_staff_cannot_clock(): void
    {
        $this->actingAs(User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]));
        foreach (['my-attendance.index', 'leave-requests.index', 'overtime-requests.index', 'attendances.index', 'attendance-corrections.index', 'leave-balances.index'] as $name) {
            $this->get(route("admin.hr.$name"))->assertForbidden();
        }
        $this->post(route('admin.hr.my-attendance.clock-in'), [])->assertForbidden();

        $exempt = $this->staff(Access::KARYAWAN, ['attendance_mode' => 'exempt']);
        $this->actingAs($exempt->user)->get(route('admin.hr.my-attendance.index'))->assertForbidden();
        $this->get(route('admin.hr.leave-requests.create'))->assertOk();

        $gone = $this->staff(Access::KARYAWAN, ['status' => 'resigned']);
        $this->actingAs($gone->user)->get(route('admin.hr.leave-requests.create'))->assertForbidden();
    }

    public function test_the_work_location_is_required_for_office_staff_and_an_account_must_be_unique(): void
    {
        $hr = $this->staff(Access::SDM);
        $this->actingAs($hr->user);
        $base = ['full_name' => 'Dewi', 'gender' => 'P', 'employment_status' => 'pkwtt', 'attendance_mode' => 'office', 'status' => 'active'];

        $this->post(route('admin.hr.employees.store'), $base)->assertSessionHasErrors('work_location_id');
        $location = WorkLocation::create(['name' => 'Kantor', 'latitude' => -6.2, 'longitude' => 106.8]);
        $this->post(route('admin.hr.employees.store'), [...$base, 'work_location_id' => $location->id, 'user_id' => $hr->user_id])->assertSessionHasErrors('user_id');
        $this->post(route('admin.hr.employees.store'), [...$base, 'work_location_id' => $location->id, 'birth_date' => now()->subYears(10)->toDateString()])->assertSessionHasErrors('birth_date');
        $this->post(route('admin.hr.employees.store'), [...$base, 'work_location_id' => $location->id])->assertSessionHasNoErrors();
    }
}
