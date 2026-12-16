<?php

namespace Tests\Feature;

use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Aplikasi mobile: area Pengajuan (cuti, lembur, koreksi) dan Perjalanan dinas milik karyawan sendiri. */
class MobileAjuanTest extends TestCase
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
        Storage::fake('local');
        Chart::ensure();
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role = '', array $attributes = []): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function annual(): LeaveType
    {
        return LeaveType::where('code', 'ANNUAL')->firstOrFail();
    }

    private function leave(Employee $employee, string $status = 'pending_manager', string $from = '2026-12-07'): LeaveRequest
    {
        return LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => $this->annual()->id, 'start_date' => $from, 'end_date' => $from, 'days' => 1, 'reason' => 'Urusan keluarga', 'status' => $status,
        ]);
    }

    /** @return array{0: Employee, 1: User, 2: User} pemohon, atasan, Keuangan */
    private function cast(): array
    {
        $boss = User::factory()->withRole(Access::MANAJER)->create(['is_active' => true]);
        $requester = $this->staff(Access::KARYAWAN, ['full_name' => 'Wahyu Ramadhan']);

        return [$requester, $boss, User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true])];
    }

    /** Perjalanan yang sudah selesai kemarin dan disetujui: uang muka 1.000.000. */
    private function approvedTrip(Employee $requester, User $boss, int $returnOffset = -1): BusinessTrip
    {
        $d = fn (int $n) => today()->addDays($n)->toDateString();
        $payload = [
            'action' => 'submit', 'depart_on' => $d($returnOffset - 1), 'return_on' => $d($returnOffset), 'origin_city' => 'Sidoarjo', 'divisions' => ['service'], 'types' => [7],
            'hotel_nights' => 1, 'hotel_rate' => 300000, 'meal_days' => 3, 'meal_rate' => 100000, 'pay_method' => 'cash', 'approver1_id' => $boss->id,
            'days' => [
                ['date' => $d($returnOffset - 1), 'city' => 'Makassar', 'customer' => 'RSUP CPI', 'cost_transit' => 300000],
                ['date' => $d($returnOffset), 'city' => 'Makassar', 'customer' => 'RSUP CPI', 'cost_local' => 100000],
            ],
        ];
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.store'), $payload)->assertSessionHasNoErrors();
        $trip = BusinessTrip::latest('id')->firstOrFail();
        $this->actingAs($boss)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHasNoErrors();

        return $trip->refresh();
    }

    /** @return array<string, mixed> */
    private function settlementPayload(BusinessTrip $trip, string $action = 'submit'): array
    {
        $dates = $trip->days()->pluck('date')->map(fn ($d) => $d->toDateString())->all();

        return [
            'action' => $action, 'actual_hotel' => 280000, 'actual_meal' => 200000, 'settlement_note' => 'Sesuai nota',
            'days' => [['date' => $dates[0], 'act_transit' => 250000], ['date' => $dates[1], 'act_local' => 80000]],
        ];
    }

    // --- Daftar pengajuan -----------------------------------------------------------------------------------------

    public function test_the_list_holds_only_my_requests_with_a_consistent_status_and_the_leave_balance(): void
    {
        [$me, $boss] = $this->cast();
        $me->update(['join_date' => now()->subMonths(18)->toDateString()]);
        $other = $this->staff(Access::KARYAWAN);
        $leave = $this->leave($me);
        $this->leave($other);
        $overtime = OvertimeRequest::create(['employee_id' => $me->id, 'date' => '2026-12-05', 'start_time' => '17:00', 'end_time' => '20:00', 'hours' => 3, 'day_type' => 'workday', 'weighted_hours' => 5.5, 'reason' => 'Instalasi USG', 'status' => 'approved']);
        $correction = AttendanceCorrection::create(['employee_id' => $me->id, 'date' => '2026-12-04', 'clock_out' => '17:00', 'reason' => 'Lupa absen pulang', 'status' => 'rejected']);
        OvertimeRequest::create(['employee_id' => $other->id, 'date' => '2026-12-05', 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'day_type' => 'workday', 'weighted_hours' => 3.5, 'reason' => 'Milik orang lain', 'status' => 'pending']);
        $trip = $this->approvedTrip($me, $boss);

        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.index'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/ajuan/index')->has('feed.items', 4)->where('feed.more', false)
            ->where('feed.items', fn ($items) => collect($items)->pluck('key')->sort()->values()->all() === collect(['leave-'.$leave->id, 'overtime-'.$overtime->id, 'correction-'.$correction->id, 'trip-'.$trip->id])->sort()->values()->all())
            ->where('feed.items', fn ($items) => collect($items)->firstWhere('kind', 'trip')['label'] === 'Perlu laporan' && collect($items)->firstWhere('kind', 'correction')['tone'] === 'red')
            ->where('leave.remaining', 11)->where('leave.total', 12)
            ->has('form.types'));

        $this->get(route('admin.mobile.ajuan.index', ['kind' => 'overtime']))->assertInertia(fn (Assert $page) => $page->where('kind', 'overtime')->has('feed.items', 1));
        $this->get(route('admin.mobile.ajuan.index', ['kind' => 'tak-dikenal']))->assertInertia(fn (Assert $page) => $page->where('kind', 'all'));
    }

    public function test_the_list_paginates_with_a_limit_and_opens_the_form_from_the_buat_query(): void
    {
        $me = $this->staff(Access::KARYAWAN);
        foreach (range(1, 45) as $i) {
            $this->leave($me, 'cancelled', now()->addDays($i)->toDateString());
        }
        $this->actingAs($me->user);

        $this->get(route('admin.mobile.ajuan.index'))->assertInertia(fn (Assert $page) => $page->has('feed.items', 40)->where('feed.more', true)->where('open', null));
        $this->get(route('admin.mobile.ajuan.index', ['limit' => 80]))->assertInertia(fn (Assert $page) => $page->has('feed.items', 45)->where('feed.more', false));
        $this->get(route('admin.mobile.ajuan.index', ['buat' => 'lembur']))->assertInertia(fn (Assert $page) => $page->where('open', 'overtime'));
        $this->get(route('admin.mobile.ajuan.index', ['buat' => 'sembarang']))->assertInertia(fn (Assert $page) => $page->where('open', null));
    }

    public function test_only_active_employees_can_use_the_area(): void
    {
        $director = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $gone = $this->staff(Access::KARYAWAN, ['status' => 'resigned']);
        $worker = $this->staff(Access::KARYAWAN);

        $this->actingAs($director)->get(route('admin.mobile.ajuan.index'))->assertForbidden();
        $this->actingAs($director)->post(route('admin.mobile.ajuan.overtime.store'), [])->assertForbidden();
        $this->actingAs($gone->user)->get(route('admin.mobile.ajuan.index'))->assertForbidden();
        $this->actingAs($worker->user)->get(route('admin.mobile.ajuan.index'))->assertOk();
    }

    // --- Cuti -----------------------------------------------------------------------------------------------------

    public function test_the_leave_preview_uses_the_desktop_rules_and_a_valid_leave_is_filed(): void
    {
        Carbon::setTestNow('2026-12-02');
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['join_date' => '2024-12-01', 'manager_id' => $boss->id]);
        $query = ['leave_type_id' => $this->annual()->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-09'];
        $this->actingAs($me->user);

        $this->getJson(route('admin.mobile.ajuan.leave.preview', $query))->assertOk()
            ->assertJsonPath('preview.days', 3)->assertJsonPath('preview.balance', 12)->assertJsonPath('preview.problem', null)->assertJsonCount(3, 'strip')->assertJsonPath('span', 3);
        $this->getJson(route('admin.mobile.ajuan.leave.preview', ['leave_type_id' => $this->annual()->id]))->assertOk()->assertJsonPath('preview', null)->assertJsonPath('strip', []);

        $this->post(route('admin.mobile.ajuan.leave.store'), [...$query, 'reason' => 'Acara keluarga'])->assertSessionHasNoErrors()->assertRedirect(route('admin.mobile.ajuan.index'))->assertSessionHas('success');
        $leave = LeaveRequest::firstOrFail();
        $this->assertSame('pending_manager', $leave->status);
        $this->assertSame(3.0, $leave->days);
        $this->assertCount(1, $boss->user->notifications, 'atasan diberi tahu');
        $this->assertSame('Acara keluarga di luar kota', $this->mobileDetailReason($me, $leave, 'Acara keluarga di luar kota'));
    }

    /** Ubah alasan lalu pastikan detail membacanya dari data, bukan karangan. */
    private function mobileDetailReason(Employee $me, LeaveRequest $leave, string $reason): string
    {
        $leave->update(['reason' => $reason]);
        $found = '';
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.show', ['leave', $leave->id]))->assertOk()->assertInertia(function (Assert $page) use (&$found) {
            $page->component('admin/m/ajuan/show')->where('rows', function ($rows) use (&$found) {
                $found = collect($rows)->firstWhere(0, 'Alasan')[1] ?? '';

                return true;
            });
        });

        return $found;
    }

    public function test_invalid_leaves_show_the_rule_on_the_field_instead_of_saving(): void
    {
        Carbon::setTestNow('2026-12-02');
        $noBalance = $this->staff(Access::KARYAWAN, ['join_date' => '2026-06-01']); // belum 12 bulan: tanpa saldo
        $me = $this->staff(Access::KARYAWAN, ['join_date' => '2024-12-01']);
        $sick = LeaveType::where('code', 'SICK')->firstOrFail();
        $store = route('admin.mobile.ajuan.leave.store');

        $this->actingAs($noBalance->user)->post($store, ['leave_type_id' => $this->annual()->id, 'start_date' => '2026-12-07', 'end_date' => '2026-12-07'])->assertSessionHasErrors('start_date');

        $this->actingAs($me->user);
        $this->post($store, ['leave_type_id' => $this->annual()->id, 'start_date' => '2026-12-09', 'end_date' => '2026-12-07'])->assertSessionHasErrors('end_date');
        $this->post($store, ['leave_type_id' => $sick->id, 'start_date' => '2026-12-03', 'end_date' => '2026-12-04'])->assertSessionHasErrors('attachments');
        $this->post($store, ['leave_type_id' => $sick->id, 'start_date' => '2026-12-03', 'end_date' => '2026-12-04', 'attachments' => [UploadedFile::fake()->image('surat.jpg')]])->assertSessionHasNoErrors();
        $this->assertCount(1, LeaveRequest::firstOrFail()->getMedia('attachments'));

        // Tanggal bentrok dengan pengajuan yang sudah ada.
        $this->post($store, ['leave_type_id' => $this->annual()->id, 'start_date' => '2026-12-04', 'end_date' => '2026-12-04'])->assertSessionHasErrors('start_date');
        $this->assertSame(1, LeaveRequest::count());
    }

    // --- Lembur dan koreksi ---------------------------------------------------------------------------------------

    public function test_overtime_is_previewed_filed_and_checked_like_on_desktop(): void
    {
        Carbon::setTestNow('2026-12-02 10:00:00');
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $this->actingAs($me->user);

        $this->getJson(route('admin.mobile.ajuan.overtime.preview', ['date' => '2026-12-02', 'start_time' => '17:00', 'end_time' => '20:00']))->assertOk()
            ->assertJsonPath('preview.hours', 3)->assertJsonPath('preview.weighted', 5.5)->assertJsonPath('preview.problem', null);

        $this->post(route('admin.mobile.ajuan.overtime.store'), ['date' => '2026-12-02', 'start_time' => '17:00', 'end_time' => '20:00', 'reason' => 'Instalasi USG'])
            ->assertSessionHasNoErrors()->assertRedirect(route('admin.mobile.ajuan.index'))->assertSessionHas('success');
        $this->post(route('admin.mobile.ajuan.overtime.store'), ['date' => '2026-12-02', 'start_time' => '20:00', 'end_time' => '23:00', 'reason' => 'Lanjut'])->assertSessionHasErrors('end_time');
        $this->post(route('admin.mobile.ajuan.overtime.store'), ['date' => '2026-12-02', 'start_time' => '', 'end_time' => '', 'reason' => ''])->assertSessionHasErrors(['start_time', 'end_time', 'reason']);

        $this->assertSame(1, OvertimeRequest::count());
        $this->assertSame($me->id, OvertimeRequest::firstOrFail()->employee_id);
        $this->assertCount(1, $boss->user->notifications);
    }

    public function test_a_correction_follows_the_window_and_cannot_be_filed_for_someone_else(): void
    {
        Carbon::setTestNow('2026-12-20 10:00:00');
        $hr = $this->staff(Access::SDM);
        $me = $this->staff(Access::KARYAWAN);
        $this->actingAs($me->user);
        $store = route('admin.mobile.ajuan.correction.store');

        $this->post($store, ['date' => '2026-11-01', 'clock_in' => '08:00', 'reason' => 'Lupa'])->assertSessionHasErrors('date');
        $this->post($store, ['date' => '2026-12-18', 'reason' => 'Tanpa jam'])->assertSessionHasErrors(['clock_in', 'clock_out']);
        $this->post($store, ['employee_id' => $hr->id, 'date' => '2026-12-18', 'clock_in' => '08:00', 'reason' => 'Atas nama lain'])->assertSessionHasErrors('employee_id');
        $this->post($store, ['date' => '2026-12-18', 'clock_in' => '08:00', 'clock_out' => '17:00', 'reason' => 'HP mati'])->assertSessionHasNoErrors()->assertRedirect(route('admin.mobile.ajuan.index'))->assertSessionHas('success');

        $this->assertSame($me->id, AttendanceCorrection::firstOrFail()->employee_id);
        $this->assertCount(1, $hr->user->notifications, 'SDM diberi tahu');
    }

    // --- Detail dan pembatalan ------------------------------------------------------------------------------------

    public function test_the_detail_shows_the_decider_and_rejection_note_and_belongs_to_the_owner_only(): void
    {
        $boss = $this->staff(Access::MANAJER, ['full_name' => 'Budi Santoso']);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $other = $this->staff(Access::KARYAWAN);
        $leave = $this->leave($me);
        $leave->update(['status' => 'rejected', 'manager_id' => $boss->user_id, 'manager_at' => now(), 'manager_note' => 'Sedang ada audit']);

        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.show', ['leave', $leave->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/ajuan/show')->where('label', 'Ditolak')->where('tone', 'red')->where('rejection.note', 'Sedang ada audit')->where('rejection.by', $boss->user->name)
            ->has('history', 2)->where('cancel_url', null));

        $this->actingAs($other->user)->get(route('admin.mobile.ajuan.show', ['leave', $leave->id]))->assertNotFound();
        $this->actingAs($other->user)->post(route('admin.mobile.ajuan.cancel', ['leave', $leave->id]))->assertNotFound();
        $this->actingAs($me->user)->get(route('admin.mobile.ajuan.show', ['leave', 9999]))->assertNotFound();
        $this->get('/admin/m/ajuan/trip/1')->assertNotFound();
    }

    public function test_the_owner_cancels_each_kind_and_a_second_cancel_is_refused(): void
    {
        $me = $this->staff(Access::KARYAWAN);
        $leave = $this->leave($me);
        $overtime = OvertimeRequest::create(['employee_id' => $me->id, 'date' => '2026-12-05', 'start_time' => '17:00', 'end_time' => '19:00', 'hours' => 2, 'day_type' => 'workday', 'weighted_hours' => 3.5, 'reason' => 'x', 'status' => 'pending']);
        $correction = AttendanceCorrection::create(['employee_id' => $me->id, 'date' => '2026-12-04', 'clock_in' => '08:00', 'reason' => 'x', 'status' => 'pending']);
        $this->actingAs($me->user);

        foreach ([['leave', $leave], ['overtime', $overtime], ['correction', $correction]] as [$kind, $record]) {
            $this->get(route('admin.mobile.ajuan.show', [$kind, $record->id]))->assertInertia(fn (Assert $page) => $page->where('cancel_url', route('admin.mobile.ajuan.cancel', [$kind, $record->id])));
            $this->post(route('admin.mobile.ajuan.cancel', [$kind, $record->id]))->assertRedirect(route('admin.mobile.ajuan.index'))->assertSessionHas('success');
            $this->assertSame('cancelled', $record->fresh()->status);
            $this->post(route('admin.mobile.ajuan.cancel', [$kind, $record->id]))->assertSessionHas('error');
        }
    }

    // --- Perjalanan dinas -----------------------------------------------------------------------------------------

    public function test_a_trip_is_filed_from_the_phone_with_the_desktop_rules(): void
    {
        [$me, $boss] = $this->cast();
        $d = fn (int $n) => today()->addDays($n)->toDateString();
        $payload = [
            'action' => 'submit', 'depart_on' => $d(1), 'return_on' => $d(2), 'origin_city' => 'Sidoarjo', 'divisions' => ['service'], 'types' => [5], 'so_number' => '',
            'hotel_nights' => 1, 'hotel_rate' => 300000, 'meal_days' => 2, 'meal_rate' => 100000, 'pay_method' => 'cash', 'approver1_id' => $boss->id,
            'days' => [['date' => $d(1), 'city' => 'Makassar', 'cost_transit' => 300000], ['date' => $d(2), 'city' => 'Makassar', 'cost_local' => '']],
        ];
        $store = route('admin.mobile.dinas.store');

        $this->actingAs($me->user)->get(route('admin.mobile.dinas.create'))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/dinas/create')->where('urls.save', $store)->where("options.approvers.{$boss->id}", $boss->name));
        $this->post($store, $payload)->assertSessionHasErrors('so_number');
        $this->assertSame(0, BusinessTrip::count());

        $response = $this->post($store, [...$payload, 'so_number' => 'SO-001'])->assertSessionHasNoErrors();
        $trip = BusinessTrip::sole();
        $response->assertRedirect(route('admin.mobile.dinas.show', $trip));
        $this->assertSame([$me->id, 'pending_1', $boss->id], [$trip->employee_id, $trip->status, $trip->approver1_id]);
        $this->assertSame(800000.0, $trip->total_advance);

        $director = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);
        $this->actingAs($director)->get(route('admin.mobile.dinas.create'))->assertForbidden();
        $this->post($store, $payload)->assertForbidden();
    }

    public function test_a_trip_detail_is_mine_alone_and_shows_the_advance_stage_and_pdf_link(): void
    {
        [$me, $boss] = $this->cast();
        $other = $this->staff(Access::KARYAWAN);
        $trip = $this->approvedTrip($me, $boss);
        $director = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);

        $this->actingAs($me->user)->get(route('admin.mobile.dinas.show', $trip))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/dinas/show')->where('trip.destination', 'Makassar')->where('trip.label', 'Perlu laporan')->where('stage', 3)
            ->where('advance.total', 1000000)->where('advance.settled', false)->where('can.settle', true)
            ->where('urls.pdf', route('admin.hr.business-trips.pdf', [$trip, 'download' => 1]))
            ->where('expenses', fn ($rows) => collect($rows)->pluck('amount', 'key')->all() == ['transit' => 300000, 'local' => 100000, 'hotel' => 300000, 'meal' => 300000]));

        $this->actingAs($other->user)->get(route('admin.mobile.dinas.show', $trip))->assertNotFound();
        $this->actingAs($boss)->get(route('admin.mobile.dinas.show', $trip))->assertForbidden();
        $this->actingAs($director)->get(route('admin.mobile.dinas.show', $trip))->assertForbidden();
    }

    public function test_receipts_are_uploaded_by_the_owner_and_the_settlement_goes_through_the_desktop_rules(): void
    {
        [$me, $boss] = $this->cast();
        $other = $this->staff(Access::KARYAWAN);
        $trip = $this->approvedTrip($me, $boss);
        $save = route('admin.mobile.dinas.settlement.save', $trip);

        // Halaman isian hanya untuk pemilik setelah perjalanan selesai.
        $this->actingAs($other->user)->get(route('admin.mobile.dinas.settlement', $trip))->assertNotFound();
        $this->actingAs($me->user)->get(route('admin.mobile.dinas.settlement', $trip))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/dinas/settlement')->where('values.actual_hotel', 300000)->where('values.days.0.act_transit', 300000)->where('max_receipts', 20));

        // Bukti: hanya pemilik; perjalanan orang lain tidak terlihat (404, lingkup visibleTo rute dinas).
        $upload = ['files' => [UploadedFile::fake()->image('nota.png')]];
        $this->actingAs($other->user)->post(route('admin.hr.business-trips.receipts.store', $trip), $upload)->assertNotFound();
        $this->actingAs($me->user)->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->create('virus.exe', 10)]])->assertSessionHasErrors('files.0');
        $this->post(route('admin.hr.business-trips.receipts.store', $trip), $upload)->assertSessionHasNoErrors();
        $this->assertCount(1, $trip->fresh()->getMedia('receipts'));

        // Orang lain tidak bisa mengirim; validasi yang sama dengan desktop (tanggal asing, biaya lain tanpa nama).
        $this->actingAs($other->user)->put($save, $this->settlementPayload($trip))->assertNotFound();
        $this->actingAs($me->user)->put($save, [...$this->settlementPayload($trip), 'days' => [['date' => '2020-01-01']]])->assertSessionHasErrors('days.0.date');
        $this->put($save, [...$this->settlementPayload($trip), 'days' => [['date' => today()->subDays(2)->toDateString(), 'act_other' => 5000]]])->assertSessionHasErrors('days.0.act_other_label');

        // Draf lalu kirim; selisih dihitung server dan kembali ke halaman mobile.
        $this->put($save, $this->settlementPayload($trip, 'draft'))->assertSessionHasNoErrors()->assertRedirect(route('admin.mobile.dinas.show', $trip))->assertSessionHas('success');
        $this->assertSame('draft', $trip->fresh()->settlement_status);
        $this->put($save, $this->settlementPayload($trip))->assertSessionHasNoErrors()->assertRedirect(route('admin.mobile.dinas.show', $trip));
        $fresh = $trip->fresh();
        $this->assertSame('submitted', $fresh->settlement_status);
        $this->assertSame(810000.0, $fresh->actual_total);
        $this->assertSame(190000.0, $fresh->settlement_balance);

        $this->get(route('admin.mobile.dinas.show', $trip))->assertInertia(fn (Assert $page) => $page
            ->where('trip.label', 'Diperiksa')->where('advance.settled', true)->where('advance.actual', 810000)->where('advance.balance', 190000)->where('can.settle', false)
            ->has('receipts', 1)->where('stage', 3));
        // Sudah dikirim: tidak bisa diubah lagi.
        $this->put($save, $this->settlementPayload($trip))->assertForbidden();
    }

    public function test_sending_the_settlement_without_a_receipt_is_refused_as_an_error_message(): void
    {
        [$me, $boss] = $this->cast();
        $trip = $this->approvedTrip($me, $boss);

        $this->actingAs($me->user)->put(route('admin.mobile.dinas.settlement.save', $trip), $this->settlementPayload($trip))->assertSessionHas('error');
        $this->assertNull($trip->fresh()->settlement_status);
    }

    public function test_the_settlement_page_stays_closed_while_the_trip_is_still_running(): void
    {
        [$me, $boss] = $this->cast();
        $trip = $this->approvedTrip($me, $boss, 1);

        $this->actingAs($me->user)->get(route('admin.mobile.dinas.settlement', $trip))->assertForbidden();
        $this->get(route('admin.mobile.dinas.show', $trip))->assertOk()->assertInertia(fn (Assert $page) => $page->where('trip.label', 'Berjalan')->where('stage', 2)->where('can.settle', false));
    }
}
