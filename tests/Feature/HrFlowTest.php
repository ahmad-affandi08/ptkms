<?php

namespace Tests\Feature;

use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\Holiday;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Support\Clock;
use App\Domain\Hr\Support\LeaveLedger;
use App\Domain\Hr\Support\Recap;
use App\Filament\Pages\AttendanceRecap;
use App\Filament\Pages\MyAttendance;
use App\Filament\Resources\AttendanceCorrectionResource\Pages\CreateAttendanceCorrection;
use App\Filament\Resources\AttendanceCorrectionResource\Pages\ListAttendanceCorrections;
use App\Filament\Resources\EmployeeResource\Pages\CreateEmployee;
use App\Filament\Resources\EmployeeResource\Pages\ListEmployees;
use App\Filament\Resources\HolidayResource\Pages\ManageHolidays;
use App\Filament\Resources\LeaveRequestResource\Pages\CreateLeaveRequest;
use App\Filament\Resources\LeaveRequestResource\Pages\ListLeaveRequests;
use App\Filament\Resources\OvertimeRequestResource\Pages\CreateOvertimeRequest;
use App\Filament\Resources\OvertimeRequestResource\Pages\ListOvertimeRequests;
use App\Filament\Resources\WorkLocationResource\Pages\ManageWorkLocations;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Filament\Actions\Testing\TestAction;
use Filament\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class HrFlowTest extends TestCase
{
    use RefreshDatabase;

    // RefreshDatabase mengisi seeder hanya sekali per proses, oleh kelas tes pertama yang jalan; samakan dengan kelas lain.
    protected bool $seed = true;

    private function office(): WorkLocation
    {
        return WorkLocation::create(['name' => 'Kantor Pusat', 'latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100, 'timezone' => 'Asia/Jakarta']);
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role = '', array $attributes = [], string ...$permissions): Employee
    {
        $user = User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function photo(): string
    {
        return UploadedFile::fake()->image('selfie.jpg', 400, 300)->get();
    }

    public function test_clocking_in_inside_the_radius_records_distance_time_and_lateness(): void
    {
        Carbon::setTestNow('2026-12-02 01:20:00'); // 08:20 WIB, jadwal 08:00
        $employee = $this->staff('', ['work_location_id' => $this->office()->id]);

        $attendance = Clock::in($employee, -6.2003, 106.8, 12, $this->photo());

        $this->assertSame('2026-12-02', $attendance->date->toDateString());
        $this->assertSame(20, $attendance->late_minutes);
        $this->assertSame('Asia/Jakarta', $attendance->timezone);
        $this->assertEqualsWithDelta(33, $attendance->in_distance_m, 3);
        $this->assertNotNull($attendance->getFirstMedia('in_photo'), 'selfie tersimpan');

        Carbon::setTestNow('2026-12-02 10:05:00'); // 17:05 WIB
        $done = Clock::out($employee, -6.2, 106.8, 8, $this->photo());
        $this->assertSame(0, $done->early_leave_minutes);
        $this->assertSame(525 - 60, $done->work_minutes);
        Carbon::setTestNow();
    }

    public function test_clock_rules_are_enforced(): void
    {
        Carbon::setTestNow('2026-12-02 01:00:00');
        $office = $this->office();
        $employee = $this->staff('', ['work_location_id' => $office->id]);
        $photo = $this->photo();

        $cases = [
            'Anda berada' => fn () => Clock::in($employee, -6.21, 106.8, 10, $photo),          // ±1,1 km
            'kurang akurat' => fn () => Clock::in($employee, -6.2, 106.8, 900, $photo),
            'Foto selfie wajib' => fn () => Clock::in($employee, -6.2, 106.8, 10, null),
            'Lokasi belum terbaca' => fn () => Clock::in($employee, null, null, null, $photo),
            'belum absen masuk' => fn () => Clock::out($employee, -6.2, 106.8, 10, $photo),
        ];
        foreach ($cases as $message => $call) {
            try {
                $call();
                $this->fail("harus ditolak: $message");
            } catch (DomainException $e) {
                $this->assertStringContainsString($message, $e->getMessage());
            }
        }

        Clock::in($employee, -6.2, 106.8, 10, $photo);
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('sudah absen masuk');
        Clock::in($employee, -6.2, 106.8, 10, $photo);
    }

    public function test_field_staff_clock_anywhere_but_the_place_is_recorded_and_exempt_staff_cannot(): void
    {
        Carbon::setTestNow('2026-12-02 01:00:00');
        $field = $this->staff(Access::TEKNISI, ['attendance_mode' => 'field', 'work_location_id' => null]);

        $attendance = Clock::in($field, -7.25, 112.75, 30, $this->photo(), 'RS Dr. Soetomo');
        $this->assertSame('field', $attendance->mode);
        $this->assertSame('RS Dr. Soetomo', $attendance->note);
        $this->assertEqualsWithDelta(-7.25, (float) $attendance->in_latitude, 0.0001);

        $exempt = $this->staff('', ['attendance_mode' => 'exempt']);
        $this->expectException(DomainException::class);
        Clock::in($exempt, -6.2, 106.8, 10, $this->photo());
    }

    public function test_the_timezone_follows_the_work_location(): void
    {
        Carbon::setTestNow('2026-12-02 17:30:00'); // 02:30 hari berikutnya di WITA
        $location = WorkLocation::create(['name' => 'Makassar', 'latitude' => -5.14, 'longitude' => 119.42, 'radius_m' => 100, 'timezone' => 'Asia/Makassar']);
        $employee = $this->staff('', ['work_location_id' => $location->id]);

        $this->assertSame('2026-12-03', Clock::today($employee)->toDateString());
        Carbon::setTestNow();
    }

    public function test_the_attendance_page_clocks_in_from_a_phone(): void
    {
        Carbon::setTestNow('2026-12-02 01:00:00');
        $employee = $this->staff(Access::TEKNISI, ['attendance_mode' => 'field']);
        $this->actingAs($employee->user);

        Livewire::test(MyAttendance::class)
            ->set('photo', UploadedFile::fake()->image('selfie.jpg'))
            ->call('clockIn', -6.9, 107.6, 15)
            ->assertNotified();

        $this->assertNotNull(Clock::todayRecord($employee)?->clock_in_at);
        $this->get('/admin/my-attendance')->assertOk()->assertSee('Absen Pulang');
        Carbon::setTestNow();
    }

    public function test_leave_goes_to_the_manager_then_hr_and_nobody_approves_their_own(): void
    {
        Carbon::setTestNow('2026-12-02');
        $boss = $this->staff(Access::MANAJER);
        $worker = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $hr = $this->staff(Access::SDM);
        $stranger = $this->staff(Access::MANAJER);
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();

        $this->actingAs($worker->user);
        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $annual->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'reason' => 'Acara keluarga'])
            ->call('create')->assertHasNoFormErrors();
        $request = LeaveRequest::firstOrFail();
        $this->assertSame('pending_manager', $request->status);
        $this->assertSame(2.0, $request->days);
        $this->assertCount(1, $boss->user->notifications, 'atasan diberi tahu lewat lonceng');

        $this->assertFalse($request->canDecideBy($worker->user), 'tidak bisa menyetujui punya sendiri');
        $this->assertFalse($request->canDecideBy($stranger->user), 'manajer lain bukan atasannya');
        $this->assertFalse($request->canDecideBy($hr->user) === false, 'SDM boleh memutuskan langsung');

        $this->actingAs($boss->user);
        Livewire::test(ListLeaveRequests::class)->callAction(TestAction::make('approve')->table($request), ['note' => 'Silakan'])->assertHasNoActionErrors();
        $this->assertSame('pending_hr', $request->fresh()->status);

        $this->actingAs($hr->user);
        Livewire::test(ListLeaveRequests::class)->callAction(TestAction::make('approve')->table($request))->assertHasNoActionErrors();
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(-2.0, (float) $request->fresh()->type->uses_balance ? LeaveBalance::where('leave_request_id', $request->id)->value('days') : 0.0);
        Carbon::setTestNow();
    }

    public function test_a_rejected_leave_needs_a_reason_and_is_scoped_to_the_viewer(): void
    {
        Carbon::setTestNow('2026-12-02');
        $boss = $this->staff(Access::MANAJER);
        $worker = $this->staff('', ['manager_id' => $boss->id]);
        $outsider = $this->staff();
        $sick = LeaveType::where('code', 'SICK')->firstOrFail();
        $request = LeaveRequest::file($worker, $sick, Carbon::parse('2026-12-03'), Carbon::parse('2026-12-03'));

        $this->actingAs($boss->user);
        Livewire::test(ListLeaveRequests::class)->assertCanSeeTableRecords([$request])
            ->callAction(TestAction::make('reject')->table($request), ['note' => ''])->assertHasActionErrors(['note' => 'required']);
        Livewire::test(ListLeaveRequests::class)->callAction(TestAction::make('reject')->table($request), ['note' => 'Sedang ada audit']);
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertCount(1, $worker->user->notifications);

        $this->actingAs($outsider->user);
        Livewire::test(ListLeaveRequests::class)->assertCanNotSeeTableRecords([$request]);
        Carbon::setTestNow();
    }

    public function test_sick_leave_over_one_day_requires_an_attachment(): void
    {
        Carbon::setTestNow('2026-12-02');
        $worker = $this->staff();
        $sick = LeaveType::where('code', 'SICK')->firstOrFail();
        $this->actingAs($worker->user);

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $sick->id, 'start_date' => '2026-12-03', 'end_date' => '2026-12-04'])
            ->call('create')->assertHasFormErrors(['attachments']);
        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $sick->id, 'start_date' => '2026-12-03', 'end_date' => '2026-12-03'])
            ->call('create')->assertHasNoFormErrors();
        Carbon::setTestNow();
    }

    public function test_the_leave_form_previews_days_and_balance_before_submitting(): void
    {
        Carbon::setTestNow('2026-12-02');
        $worker = $this->staff('', ['join_date' => '2024-12-01']);
        $this->actingAs($worker->user);

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => LeaveType::where('code', 'ANNUAL')->value('id'), 'start_date' => '2026-12-07', 'end_date' => '2026-12-09'])
            ->assertSee('3 hari kerja')->assertSee('sisa saldo 12');
        Carbon::setTestNow();
    }

    public function test_the_dashboard_shows_the_hr_widget_to_employees_and_hides_it_from_outsiders(): void
    {
        $worker = $this->staff(Access::KARYAWAN);
        $this->actingAs($worker->user);
        $this->get('/admin')->assertOk()->assertSee('Absen hari ini')->assertSee('Saldo cuti tahunan');

        $this->actingAs(User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]));
        $this->get('/admin')->assertOk()->assertDontSee('Absen hari ini');
    }

    public function test_an_invalid_leave_shows_the_rule_instead_of_saving(): void
    {
        Carbon::setTestNow('2026-12-02');
        $worker = $this->staff('', ['join_date' => '2026-06-01']); // belum 12 bulan: tanpa saldo
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();
        $this->actingAs($worker->user);

        Livewire::test(CreateLeaveRequest::class)
            ->fillForm(['leave_type_id' => $annual->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-07'])
            ->call('create')->assertHasErrors(['data.start_date']);
        $this->assertSame(0, LeaveRequest::count());
        Carbon::setTestNow();
    }

    public function test_overtime_is_requested_checked_and_approved_by_the_manager(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $boss = $this->staff(Access::MANAJER);
        $worker = $this->staff('', ['manager_id' => $boss->id]);
        $this->actingAs($worker->user);

        Livewire::test(CreateOvertimeRequest::class)
            ->fillForm(['date' => '2026-12-02', 'start_time' => '17:00', 'end_time' => '20:00', 'reason' => 'Instalasi USG'])
            ->call('create')->assertHasNoFormErrors();
        Livewire::test(CreateOvertimeRequest::class)
            ->fillForm(['date' => '2026-12-02', 'start_time' => '20:00', 'end_time' => '23:00', 'reason' => 'Lanjut'])
            ->call('create')->assertHasErrors(['data.end_time']);

        $request = OvertimeRequest::firstOrFail();
        $this->assertSame(3.0, $request->hours);
        $this->assertSame(5.5, $request->weighted_hours);

        $this->actingAs($boss->user);
        Livewire::test(ListOvertimeRequests::class)->callAction(TestAction::make('approve')->table($request));
        $this->assertSame('approved', $request->fresh()->status);
        Carbon::setTestNow();
    }

    public function test_an_approved_correction_fixes_the_attendance_and_recalculates_it(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $location = $this->office();
        $boss = $this->staff(Access::MANAJER);
        $worker = $this->staff('', ['manager_id' => $boss->id, 'work_location_id' => $location->id]);
        $this->actingAs($worker->user);

        Livewire::test(CreateAttendanceCorrection::class)
            ->fillForm(['date' => '2026-12-01', 'clock_in' => '08:05', 'clock_out' => '17:00', 'reason' => 'HP mati'])
            ->call('create')->assertHasNoFormErrors();
        $correction = AttendanceCorrection::firstOrFail();
        $this->assertCount(1, $boss->user->notifications);

        $this->assertFalse($correction->canDecideBy($worker->user));
        $this->actingAs($boss->user);
        Livewire::test(ListAttendanceCorrections::class)->callAction(TestAction::make('approve')->table($correction));

        $attendance = Attendance::where('employee_id', $worker->id)->firstOrFail();
        $this->assertSame('correction', $attendance->source);
        $this->assertSame(5, $attendance->late_minutes);
        $this->assertSame(535 - 60 - 0, $attendance->work_minutes + 0 === 535 - 60 ? 475 : -1);
        Carbon::setTestNow();
    }

    public function test_the_monthly_recap_counts_present_late_leave_sick_absent_and_overtime(): void
    {
        Carbon::setTestNow('2026-12-11 12:00:00'); // Jumat; absen sampai Kamis 10 Des yang dihitung
        $employee = $this->staff('', ['join_date' => '2020-01-01']);
        Holiday::create(['date' => '2026-12-03', 'name' => 'Libur Uji', 'type' => 'company']);
        $row = fn (string $date, string $in, string $out) => Attendance::create([
            'employee_id' => $employee->id, 'date' => $date, 'timezone' => 'Asia/Jakarta', 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00', 'break_minutes' => 60,
            'clock_in_at' => Carbon::parse("$date $in", 'Asia/Jakarta')->utc(), 'clock_out_at' => Carbon::parse("$date $out", 'Asia/Jakarta')->utc(),
        ]);
        foreach (['2026-12-01' => ['08:00', '17:00'], '2026-12-02' => ['08:30', '17:00']] as $date => [$in, $out]) {
            $a = $row($date, $in, $out);
            $a->recalculate();
            $a->save();
        }
        // 4 Des (Jumat) sakit, 7-8 Des cuti tahunan; 9 Des tanpa kabar = alfa; 10 Des alfa; 3 Des libur
        LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => LeaveType::where('code', 'SICK')->value('id'), 'start_date' => '2026-12-04', 'end_date' => '2026-12-04', 'days' => 1, 'status' => 'approved']);
        LeaveRequest::create(['employee_id' => $employee->id, 'leave_type_id' => LeaveType::where('code', 'ANNUAL')->value('id'), 'start_date' => '2026-12-07', 'end_date' => '2026-12-08', 'days' => 2, 'status' => 'approved']);
        OvertimeRequest::create(['employee_id' => $employee->id, 'date' => '2026-12-02', 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'day_type' => 'workday', 'weighted_hours' => 3.5, 'reason' => 'x', 'status' => 'approved']);

        $rows = Recap::month(Carbon::parse('2026-12-01'), [$employee->id]);

        $this->assertCount(1, $rows);
        $this->assertSame(1, $rows[0]['present'] - 1, 'dua hari hadir');
        $this->assertSame(1, $rows[0]['late_count']);
        $this->assertSame(30, $rows[0]['late_minutes']);
        $this->assertSame(1, $rows[0]['sick']);
        $this->assertSame(2, $rows[0]['leave']);
        $this->assertSame(2, $rows[0]['absent'], '9 dan 10 Des');
        $this->assertSame(2.0, $rows[0]['overtime_hours']);
        $this->assertSame(3.5, $rows[0]['overtime_weighted']);
        $this->assertSame(22, $rows[0]['workdays'], '23 hari kerja Senin–Jumat dikurangi 1 libur');
        Carbon::setTestNow();
    }

    public function test_hr_creates_employees_and_sensitive_data_is_encrypted_hidden_and_not_logged(): void
    {
        $hr = $this->staff(Access::SDM);
        $this->actingAs($hr->user);

        Livewire::test(CreateEmployee::class)
            ->fillForm(['full_name' => 'Budi Santoso', 'gender' => 'L', 'employment_status' => 'pkwt', 'attendance_mode' => 'field', 'status' => 'active',
                'nik' => '3174010101900001', 'npwp' => '12.345.678.9-012.000', 'bank_name' => 'BCA', 'bank_account_no' => '1234567890'])
            ->call('create')->assertHasNoFormErrors();

        $employee = Employee::where('full_name', 'Budi Santoso')->firstOrFail();
        $this->assertStringStartsWith('KMS-', $employee->employee_no);
        $this->assertSame('3174010101900001', $employee->nik);
        $this->assertSame('123456789012000', $employee->npwp, 'tanda baca dibuang');
        $this->assertStringNotContainsString('3174010101900001', (string) \DB::table('employees')->where('id', $employee->id)->value('nik'), 'terenkripsi di database');
        $this->assertStringNotContainsString('3174010101900001', Activity::all()->toJson(), 'tidak masuk log audit');
        $this->assertStringNotContainsString('1234567890', Activity::all()->toJson());

        Livewire::test(CreateEmployee::class)->fillForm(['full_name' => 'X', 'nik' => '123'])->call('create')->assertHasFormErrors(['nik']);
    }

    public function test_sensitive_fields_need_their_own_permission_and_basic_viewers_cannot_edit(): void
    {
        $viewer = $this->staff('', [], 'karyawan.lihat');
        $this->actingAs($viewer->user);

        $this->get('/admin/employees')->assertOk();
        $this->get('/admin/employees/create')->assertForbidden();
        $this->get("/admin/employees/{$viewer->id}/edit")->assertForbidden();

        $plain = $this->staff(Access::KARYAWAN);
        $this->actingAs($plain->user);
        $this->get('/admin/employees')->assertForbidden();
        $this->get('/admin/my-attendance')->assertOk();
        $this->get('/admin/leave-requests')->assertOk();
        $this->get('/admin/attendance-recap')->assertForbidden();
        $this->get('/admin/leave-types')->assertForbidden();
    }

    public function test_offboarding_deactivates_the_login_and_keeps_the_history(): void
    {
        $hr = $this->staff(Access::SDM);
        $leaver = $this->staff(Access::TEKNISI);
        $this->actingAs($hr->user);

        Livewire::test(ListEmployees::class)->filterTable('status', null)
            ->callAction(TestAction::make('offboard')->table($leaver), ['status' => 'resigned', 'end_date' => '2026-12-31', 'end_reason' => 'Pindah kota'])
            ->assertHasNoActionErrors();

        $this->assertSame('resigned', $leaver->fresh()->status);
        $this->assertFalse((bool) $leaver->user->fresh()->is_active);
        $this->assertTrue(Employee::whereKey($leaver->id)->exists());
    }

    public function test_the_recap_page_is_scoped_and_downloads_csv(): void
    {
        $boss = $this->staff(Access::MANAJER, ['full_name' => 'Pak Bos']);
        $mine = $this->staff('', ['manager_id' => $boss->id, 'full_name' => 'Anak Buah']);
        $other = $this->staff('', ['full_name' => 'Orang Lain']);

        $this->actingAs($boss->user);
        Livewire::test(AttendanceRecap::class)->assertSee('Anak Buah')->assertDontSee('Orang Lain');

        $this->actingAs($this->staff(Access::SDM)->user);
        Livewire::test(AttendanceRecap::class)->assertSee('Orang Lain')->callAction('csv')->assertFileDownloaded();
        $this->assertSame([$boss->id, $mine->id], $boss->user->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim'));
        $this->assertNotContains($other->id, $boss->user->employeeIdsFor('absensi.kelola', 'absensi.lihat-tim'));
    }

    public function test_manager_scope_includes_indirect_reports_and_never_loops(): void
    {
        $a = $this->staff();
        $b = $this->staff('', ['manager_id' => $a->id]);
        $c = $this->staff('', ['manager_id' => $b->id]);
        $a->update(['manager_id' => $c->id]); // siklus salah input tidak boleh membuat loop tak berujung

        $this->assertEqualsCanonicalizing([$b->id, $c->id], $a->subordinateIds());
        $this->assertTrue($a->isSubordinate($c));
    }

    public function test_gps_accuracy_is_forgiven_a_little_but_never_a_lot(): void
    {
        Carbon::setTestNow('2026-12-02 01:00:00');
        $employee = $this->staff('', ['work_location_id' => $this->office()->id]);
        $photo = $this->photo();

        // ±133 m dari kantor (radius 100) dengan akurasi 40 m: bisa saja sebenarnya di dalam, jadi diterima.
        $this->assertNotNull(Clock::in($employee, -6.2012, 106.8, 40, $photo)->clock_in_at);
        Attendance::query()->delete();

        // ±222 m dengan akurasi 40 m tetap ditolak (maksimal 50 m yang dimaafkan).
        $this->expectException(DomainException::class);
        Clock::in($employee, -6.202, 106.8, 40, $photo);
    }

    public function test_the_work_location_form_can_start_from_the_phones_position(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);

        Livewire::test(ManageWorkLocations::class)
            ->call('useHere', -6.2, 106.8)
            ->assertActionMounted('create')
            ->assertActionDataSet(['latitude' => -6.2, 'longitude' => 106.8, 'radius_m' => 100]);
    }

    public function test_a_night_shift_can_clock_out_after_midnight_and_cannot_clock_in_twice(): void
    {
        Carbon::setTestNow('2026-12-02 14:00:00'); // 21:00 WIB
        $employee = $this->staff(Access::TEKNISI, ['attendance_mode' => 'field']);
        $photo = $this->photo();
        $in = Clock::in($employee, -6.2, 106.8, 10, $photo);

        Carbon::setTestNow('2026-12-02 22:30:00'); // 05:30 WIB hari berikutnya
        $this->assertTrue(Clock::current($employee)->is($in), 'catatan kemarin masih berjalan');
        $this->assertSame('2026-12-03', Clock::today($employee)->toDateString());
        $out = Clock::out($employee, -6.2, 106.8, 10, $photo);
        $this->assertTrue($out->is($in));
        $this->assertSame(450, $out->work_minutes, '21:00 sampai 05:30 dikurangi istirahat 60 menit');

        $other = $this->staff(Access::TEKNISI, ['attendance_mode' => 'field']);
        Carbon::setTestNow('2026-12-02 14:00:00');
        Clock::in($other, -6.2, 106.8, 10, $photo);
        Carbon::setTestNow('2026-12-02 22:30:00');
        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('belum dilakukan');
        Clock::in($other, -6.2, 106.8, 10, $photo);
    }

    public function test_recap_does_not_mark_absent_before_attendance_started_and_counts_missing_checkouts(): void
    {
        Carbon::setTestNow('2026-12-11 12:00:00');
        $employee = $this->staff('', ['join_date' => '2020-01-01']);

        $before = Recap::month(Carbon::parse('2026-12-01'), [$employee->id]);
        $this->assertSame(0, $before[0]['absent'], 'belum ada absensi sama sekali: tidak ada yang dihitung alfa');

        Attendance::create(['employee_id' => $employee->id, 'date' => '2026-12-07', 'timezone' => 'Asia/Jakarta', 'clock_in_at' => Carbon::parse('2026-12-07 01:00:00', 'UTC'), 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00']);
        $after = Recap::month(Carbon::parse('2026-12-01'), [$employee->id]);
        $this->assertSame(3, $after[0]['absent'], 'alfa dihitung sejak 7 Des: 8, 9, 10 Des');
        $this->assertSame(1, $after[0]['no_checkout']);
        Carbon::setTestNow();
    }

    public function test_reminders_are_sent_once_for_forgotten_checkout_and_ending_contracts(): void
    {
        Carbon::setTestNow('2026-12-02 11:00:00'); // 18:00 WIB
        $hr = $this->staff(Access::SDM);
        $worker = $this->staff('', ['contract_end_date' => '2027-01-01', 'employment_status' => 'pkwt']);
        Attendance::create(['employee_id' => $worker->id, 'date' => '2026-12-02', 'timezone' => 'Asia/Jakarta', 'clock_in_at' => Carbon::parse('2026-12-02 01:00:00', 'UTC'), 'scheduled_start' => '08:00:00', 'scheduled_end' => '17:00:00']);

        $this->artisan('hr:remind')->assertSuccessful();
        $this->artisan('hr:remind')->assertSuccessful();

        $this->assertSame(['Jangan lupa absen pulang'], $worker->user->fresh()->notifications->pluck('data.title')->all());
        $this->assertSame(['Kontrak berakhir 30 hari lagi'], $hr->user->fresh()->notifications->pluck('data.title')->all());
        Carbon::setTestNow();
    }

    public function test_pasting_a_holiday_list_adds_valid_rows_and_reports_the_bad_ones(): void
    {
        [$rows, $errors] = Holiday::parse("2027-03-10; Idul Fitri 1448 H; nasional\n2027-03-09; Cuti Bersama Idul Fitri; bersama\n\n2027-02-30; Salah tanggal\nbukan tanggal; X");

        $this->assertCount(2, $rows);
        $this->assertSame('collective', $rows[1]['type']);
        $this->assertCount(2, $errors);
        $this->assertStringContainsString('Baris 4', $errors[0]);
    }

    public function test_the_paste_action_adds_holidays_and_skips_existing_dates(): void
    {
        $this->actingAs($this->staff(Access::SDM)->user);
        Holiday::create(['date' => '2027-03-10', 'name' => 'Sudah ada', 'type' => 'national']);

        Livewire::test(ManageHolidays::class)
            ->callAction('paste', ['list' => "2027-03-10; Idul Fitri; nasional\n2027-03-11; Idul Fitri hari kedua; nasional"])->assertHasNoActionErrors();

        $this->assertSame(['Sudah ada', 'Idul Fitri hari kedua'], Holiday::whereBetween('date', ['2027-03-10', '2027-03-11'])->orderBy('date')->pluck('name')->all());
    }

    public function test_a_collective_leave_day_deducts_one_annual_day_once_and_skips_empty_balances(): void
    {
        Carbon::setTestNow('2026-12-02');
        $rich = $this->staff('', ['join_date' => '2024-01-01']);
        $newbie = $this->staff('', ['join_date' => '2026-09-01']);
        $holiday = Holiday::create(['date' => '2026-12-24', 'name' => 'Cuti Bersama Natal', 'type' => 'collective']);
        $annual = LeaveType::where('code', 'ANNUAL')->firstOrFail();

        $this->assertSame(['applied' => 1, 'skipped' => 1 + Employee::count() - 2], $holiday->deductAnnualLeave());
        $this->assertSame(11.0, LeaveLedger::balance($rich, $annual, Carbon::parse('2026-12-24')));
        $this->assertSame(0.0, LeaveLedger::balance($newbie, $annual, Carbon::parse('2026-12-24')));

        $holiday->deductAnnualLeave();
        $this->assertSame(11.0, LeaveLedger::balance($rich, $annual, Carbon::parse('2026-12-24')), 'tidak dipotong dua kali');
        Carbon::setTestNow();
    }

    public function test_hr_creates_a_login_for_an_employee_with_no_special_rights(): void
    {
        Notification::fake();
        $hr = $this->staff(Access::SDM);
        $newHire = Employee::factory()->create(['full_name' => 'Sari Baru', 'user_id' => null]);
        $this->actingAs($hr->user);

        Livewire::test(ListEmployees::class)->callAction(TestAction::make('account')->table($newHire), ['email' => 'sari@example.test'])->assertHasNoActionErrors();
        Livewire::test(ListEmployees::class)->assertTableActionHidden('account', $newHire->fresh());

        $user = User::where('email', 'sari@example.test')->firstOrFail();
        $this->assertSame($user->id, $newHire->fresh()->user_id);
        $this->assertSame([Access::KARYAWAN], $user->getRoleNames()->all());
        $this->assertCount(0, $user->getAllPermissions());
        Notification::assertSentTo($user, ResetPassword::class);

        $another = Employee::factory()->create(['user_id' => null]);
        Livewire::test(ListEmployees::class)->callAction(TestAction::make('account')->table($another), ['email' => 'sari@example.test'])->assertHasActionErrors(['email']);
    }
}
