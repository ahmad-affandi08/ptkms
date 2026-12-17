<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Attendance;
use App\Domain\Hr\Models\AttendanceCorrection;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\LeaveBalance;
use App\Domain\Hr\Models\LeaveRequest;
use App\Domain\Hr\Models\LeaveType;
use App\Domain\Hr\Models\OvertimeRequest;
use App\Domain\Inventory\Models\Item;
use App\Domain\Inventory\Models\Warehouse;
use App\Domain\Mobile\Http\Controllers\PersetujuanFeed;
use App\Domain\Purchasing\Models\PurchaseOrder;
use App\Domain\Purchasing\Models\Supplier;
use App\Domain\Purchasing\Models\SupplierBill;
use App\Domain\Purchasing\Models\SupplierPayment;
use App\Domain\Sales\Models\Customer;
use App\Domain\Sales\Models\Quotation;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Aplikasi mobile: kotak masuk Persetujuan (daftar, hitungan, detail, setujui dan tolak) untuk atasan dan pemutus. */
class MobilePersetujuanTest extends TestCase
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

    private function user(string $role): User
    {
        return User::factory()->withRole($role)->create(['is_active' => true]);
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role, array $attributes = []): Employee
    {
        $user = $this->user($role);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    private function leave(Employee $employee, string $status = 'pending_manager', string $from = '2026-12-21'): LeaveRequest
    {
        return LeaveRequest::create([
            'employee_id' => $employee->id, 'leave_type_id' => LeaveType::where('code', 'ANNUAL')->firstOrFail()->id, 'start_date' => $from, 'end_date' => $from, 'days' => 1, 'reason' => 'Urusan keluarga', 'status' => $status,
        ]);
    }

    private function overtime(Employee $employee): OvertimeRequest
    {
        return OvertimeRequest::create(['employee_id' => $employee->id, 'date' => '2026-12-10', 'start_time' => '17:00', 'end_time' => '20:00', 'hours' => 3, 'day_type' => 'workday', 'weighted_hours' => 5.5, 'reason' => 'Instalasi USG', 'status' => 'pending']);
    }

    private function correction(Employee $employee): AttendanceCorrection
    {
        return AttendanceCorrection::create(['employee_id' => $employee->id, 'date' => '2026-12-10', 'clock_in' => '08:00', 'clock_out' => '17:00', 'reason' => 'Lupa absen', 'status' => 'pending']);
    }

    /** Perjalanan dinas yang sudah dikirim ke `$boss` (menunggu tahap 1), atau disetujui dan sudah selesai bila `$approved`. */
    private function trip(Employee $requester, User $boss, bool $approved = false): BusinessTrip
    {
        $d = fn (int $n) => today()->addDays($n)->toDateString();
        $payload = [
            'action' => 'submit', 'depart_on' => $d($approved ? -2 : 3), 'return_on' => $d($approved ? -1 : 4), 'origin_city' => 'Sidoarjo', 'divisions' => ['service'], 'types' => [7],
            'hotel_nights' => 1, 'hotel_rate' => 300000, 'meal_days' => 3, 'meal_rate' => 100000, 'pay_method' => 'cash', 'approver1_id' => $boss->id,
            'days' => [
                ['date' => $d($approved ? -2 : 3), 'city' => 'Makassar', 'customer' => 'RSUP CPI', 'cost_transit' => 300000],
                ['date' => $d($approved ? -1 : 4), 'city' => 'Makassar', 'customer' => 'RSUP CPI', 'cost_local' => 100000],
            ],
        ];
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.store'), $payload)->assertSessionHasNoErrors();
        $trip = BusinessTrip::latest('id')->firstOrFail();
        if ($approved) {
            $this->actingAs($boss)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHasNoErrors();
        }

        return $trip->refresh();
    }

    private function customer(): Customer
    {
        return Customer::create(['name' => 'RS Harapan Kita', 'type' => 'hospital', 'status' => 'active', 'payment_terms_days' => 30]);
    }

    /** Penawaran dengan satu baris berdiskon `$discount` persen, sudah diajukan oleh sales (menunggu manajer bila 6–10%, direktur bila di atasnya). */
    private function quote(float $discount, array $attributes = []): Quotation
    {
        $sales = $this->user(Access::SALES);
        $quote = Quotation::create(['customer_id' => $this->customer()->id, 'owner_id' => $sales->id, ...$attributes]);
        $quote->lines()->create(['description' => 'USG 4D', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'discount_pct' => $discount, 'tax_rate' => 0]);
        $quote->refresh()->submit($sales);

        return $quote->refresh();
    }

    private function order(?User $creator = null): PurchaseOrder
    {
        $order = PurchaseOrder::create([
            'supplier_id' => Supplier::create(['name' => 'PT Medika Prima', 'payment_terms_days' => 30])->id,
            'warehouse_id' => Warehouse::firstOrCreate(['code' => 'GD1'], ['name' => 'Gudang Utama', 'is_default' => true])->id,
            'created_by' => ($creator ?? $this->user(Access::GUDANG))->id, 'status' => 'pending_approval',
        ]);
        $order->lines()->create(['item_id' => Item::firstOrCreate(['sku' => 'TIP-1'], ['name' => 'Tip USG', 'sell_price' => 1000000, 'unit' => 'unit'])->id, 'description' => 'Tip USG', 'qty' => 2, 'unit' => 'unit', 'unit_price' => 500000, 'tax_rate' => 0]);

        return $order->refresh();
    }

    /** Pembayaran pemasok menunggu persetujuan dengan satu tagihan terbuka. */
    private function payment(User $creator): SupplierPayment
    {
        $supplier = Supplier::create(['name' => 'PT Alkes Jaya', 'payment_terms_days' => 30]);
        $bill = SupplierBill::create(['supplier_id' => $supplier->id, 'supplier_invoice_no' => 'INV-77']);
        $bill->lines()->create(['description' => 'Jasa', 'qty' => 1, 'unit_price' => 1000000, 'tax_rate' => 0]);
        $bill->refresh()->post($creator);
        $payment = SupplierPayment::create(['supplier_id' => $supplier->id, 'created_by' => $creator->id]);
        $payment->allocations()->create(['supplier_bill_id' => $bill->id, 'amount' => 400000]);

        return $payment->refresh();
    }

    private function voucher(string $status = 'submitted', ?User $maker = null): FinanceVoucher
    {
        return FinanceVoucher::factory()->withItem(750000)->create(['status' => $status, 'maker_id' => ($maker ?? $this->user(Access::KEUANGAN))->id, 'submitted_at' => now()]);
    }

    /** @return array<string, mixed> */
    private function inbox(User $user, array $query = []): array
    {
        return $this->actingAs($user)->get(route('admin.mobile.persetujuan.index', $query))->assertOk()->viewData('page')['props'];
    }

    /** @return list<string> */
    private function keys(User $user, array $query = []): array
    {
        $keys = array_column($this->inbox($user, $query)['feed']['items'], 'key');
        sort($keys);

        return $keys;
    }

    private function decide(User $user, string $kind, int $id, string $action = 'approve', array $data = [])
    {
        return $this->actingAs($user)->post(route("admin.mobile.persetujuan.$action", [$kind, $id]), $data);
    }

    // --- Daftar dan hitungan --------------------------------------------------------------------------------------

    public function test_a_team_manager_sees_only_pending_requests_of_subordinates(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $mine = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $grand = $this->staff(Access::KARYAWAN, ['manager_id' => $mine->id]);
        $stranger = $this->staff(Access::KARYAWAN);

        $leave = $this->leave($mine);
        $this->leave($stranger);
        $this->leave($mine, 'pending_hr', '2026-12-22');
        $this->leave($mine, 'approved', '2026-12-23');
        $ownLeave = $this->leave($boss);
        $overtime = $this->overtime($grand);
        $this->overtime($stranger);
        $correction = $this->correction($mine);

        $this->assertEqualsCanonicalizing(['correction-'.$correction->id, 'leave-'.$leave->id, 'overtime-'.$overtime->id], $this->keys($boss->user));
        $this->assertNotContains('leave-'.$ownLeave->id, $this->keys($boss->user), 'tidak memutuskan pengajuan sendiri');

        $props = $this->inbox($boss->user);
        $this->assertSame(3, $props['total']);
        $this->assertSame(['leave', 'overtime', 'correction', 'claim', 'loan', 'trip', 'quotation', 'order', 'payment', 'voucher'], array_column($props['filters'], 'value'));
        $this->assertSame(['leave-'.$leave->id], array_column($this->inbox($boss->user, ['kind' => 'leave'])['feed']['items'], 'key'));
    }

    public function test_hr_decides_both_stages_for_everyone_but_not_its_own_requests(): void
    {
        $hr = $this->staff(Access::SDM);
        $a = $this->staff(Access::KARYAWAN);
        $first = $this->leave($a);
        $second = $this->leave($a, 'pending_hr', '2026-12-22');
        $own = $this->leave($hr);
        $ownOvertime = $this->overtime($hr);

        $keys = $this->keys($hr->user);
        $this->assertEqualsCanonicalizing(['leave-'.$first->id, 'leave-'.$second->id], $keys);
        $this->assertNotContains('leave-'.$own->id, $keys);
        $this->assertNotContains('overtime-'.$ownOvertime->id, $keys);
    }

    public function test_the_list_is_oldest_first_with_the_age_of_each_request(): void
    {
        $hr = $this->staff(Access::SDM);
        $a = $this->staff(Access::KARYAWAN);
        $fresh = $this->leave($a);
        $old = $this->leave($a, 'pending_manager', '2026-12-24');
        LeaveRequest::whereKey($old->id)->update(['created_at' => now()->subDays(5)]);

        $items = $this->inbox($hr->user)['feed']['items'];

        $this->assertSame(['leave-'.$old->id, 'leave-'.$fresh->id], array_column($items, 'key'));
        $this->assertSame('5 hari', $items[0]['age']);
        $this->assertTrue($items[0]['late']);
        $this->assertFalse($items[1]['late']);
    }

    public function test_count_matches_the_number_of_rows_for_every_kind(): void
    {
        $director = $this->staff(Access::DIREKTUR);
        $boss = $this->staff(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $finance = $this->user(Access::KEUANGAN);
        $this->leave($emp);
        $this->overtime($emp);
        $this->correction($emp);
        $this->trip($emp, $boss->user);
        $this->quote(8);
        $this->quote(12);
        $this->order();
        $this->payment($finance);
        $this->voucher();
        $this->voucher('approved');

        foreach ([$director->user, $boss->user] as $user) {
            $props = $this->inbox($user);
            $this->assertSame(PersetujuanFeed::count($user), $props['total']);
            $this->assertSame($props['total'], count($props['feed']['items']), 'hitungan = baris daftar ('.$user->name.')');
            $this->assertFalse($props['feed']['more']);
        }
        // Direktur: cuti, lembur, koreksi, kedua penawaran, pesanan, pembayaran, voucher, dan tanda tangan (dinas hanya untuk atasan yang ditunjuk).
        $this->assertSame(9, PersetujuanFeed::count($director->user));
        // Manajer: cuti, lembur, koreksi, dinas, penawaran 8% (bukan 12%), pesanan, pembayaran, voucher; tanpa izin tanda tangan.
        $this->assertSame(8, PersetujuanFeed::count($boss->user));
        $this->assertSame(0, PersetujuanFeed::count($this->user(Access::KARYAWAN)));
    }

    public function test_pagination_marks_more_rows(): void
    {
        $hr = $this->staff(Access::SDM);
        $a = $this->staff(Access::KARYAWAN);
        foreach (range(1, 41) as $i) {
            $this->leave($a, 'pending_manager', '2027-01-'.str_pad((string) (($i % 28) + 1), 2, '0', STR_PAD_LEFT));
        }

        $props = $this->inbox($hr->user);
        $this->assertCount(40, $props['feed']['items']);
        $this->assertTrue($props['feed']['more']);
        $this->assertSame(41, $props['total']);
        $this->assertCount(41, $this->inbox($hr->user, ['limit' => 80])['feed']['items']);
    }

    public function test_users_without_any_right_get_403_and_foreign_kinds_are_forbidden(): void
    {
        $employee = $this->staff(Access::KARYAWAN);
        $other = $this->staff(Access::KARYAWAN);
        $leave = $this->leave($other);

        $this->actingAs($employee->user)->get(route('admin.mobile.persetujuan.index'))->assertForbidden();
        $this->get(route('admin.mobile.persetujuan.show', ['leave', $leave->id]))->assertForbidden();
        $this->post(route('admin.mobile.persetujuan.approve', ['leave', $leave->id]))->assertForbidden();

        // Pemegang izin cuti saja tidak boleh membuka pesanan pembelian.
        $hr = $this->staff(Access::SDM);
        $order = $this->order();
        $this->actingAs($hr->user)->get(route('admin.mobile.persetujuan.show', ['order', $order->id]))->assertForbidden();
        auth()->logout();
        $this->get(route('admin.mobile.persetujuan.index'))->assertRedirect();
    }

    public function test_the_sidebar_tab_route_name_exists_for_the_home_screen(): void
    {
        $this->assertSame(url('/admin/m/persetujuan'), route('admin.mobile.persetujuan.index'));
    }

    // --- Cuti, lembur, koreksi -----------------------------------------------------------------------------------

    public function test_leave_goes_manager_then_hr_and_hr_approval_spends_the_balance(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $hr = $this->staff(Access::SDM);
        $emp = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $leave = $this->leave($emp);

        $this->actingAs($boss->user)->get(route('admin.mobile.persetujuan.show', ['leave', $leave->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('admin/m/persetujuan/show')->where('title', 'Cuti Tahunan')->where('who', $emp->full_name)->where('decision.reject', 'Tolak')->where('confirm', null));

        $this->decide($boss->user, 'leave', $leave->id)->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('success', 'Cuti disetujui dan diteruskan ke SDM.');
        $this->assertSame('pending_hr', $leave->fresh()->status);
        $this->assertNotContains('leave-'.$leave->id, $this->keys($boss->user));
        $this->assertContains('leave-'.$leave->id, $this->keys($hr->user));
        $this->assertSame(0, LeaveBalance::where('leave_request_id', $leave->id)->where('kind', 'usage')->count());

        $this->decide($hr->user, 'leave', $leave->id)->assertSessionHas('success', 'Cuti disetujui.');
        $this->assertSame('approved', $leave->fresh()->status);
        $this->assertSame(1, LeaveBalance::where('leave_request_id', $leave->id)->where('kind', 'usage')->count(), 'saldo cuti terpotong');
        $this->assertSame(1, $emp->user->unreadNotifications()->where('data->title', 'Cuti disetujui')->count());
    }

    public function test_a_rejection_needs_a_note_and_notifies_the_requester(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $leave = $this->leave($emp);
        $overtime = $this->overtime($emp);

        $this->decide($boss->user, 'leave', $leave->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($boss->user, 'leave', $leave->id, 'reject', ['note' => '   '])->assertSessionHasErrors('note');
        $this->decide($boss->user, 'leave', $leave->id, 'reject', ['note' => str_repeat('x', 256)])->assertSessionHasErrors('note');
        $this->assertSame('pending_manager', $leave->fresh()->status);

        $this->decide($boss->user, 'leave', $leave->id, 'reject', ['note' => 'Bentrok jadwal servis'])->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('success', 'Cuti ditolak.');
        $this->assertSame(['rejected', 'Bentrok jadwal servis'], [$leave->fresh()->status, $leave->fresh()->manager_note]);
        $this->assertSame(1, $emp->user->unreadNotifications()->where('data->title', 'Cuti ditolak')->count());

        $this->decide($boss->user, 'overtime', $overtime->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($boss->user, 'overtime', $overtime->id, 'reject', ['note' => 'Tidak ada SPK'])->assertSessionHas('success', 'Lembur ditolak.');
        $this->assertSame('rejected', $overtime->fresh()->status);
    }

    public function test_overtime_and_correction_approval_have_the_desktop_effects(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $overtime = $this->overtime($emp);
        $correction = $this->correction($emp);

        $this->decide($boss->user, 'overtime', $overtime->id)->assertSessionHas('success', 'Lembur disetujui.');
        $this->assertSame(['approved', $boss->user->id], [$overtime->fresh()->status, $overtime->fresh()->decided_by]);
        $this->assertSame(1, $emp->user->unreadNotifications()->where('data->title', 'Lembur disetujui')->count());

        $this->decide($boss->user, 'correction', $correction->id);
        $this->assertSame('approved', $correction->fresh()->status);
        $this->assertSame('08:00', Attendance::where('employee_id', $emp->id)->whereDate('date', '2026-12-10')->firstOrFail()->clock_in_at->timezone('Asia/Jakarta')->format('H:i'));

        $this->decide($boss->user, 'correction', $correction->id, 'reject', ['note' => 'x'])->assertSessionHas('error');
    }

    public function test_a_stranger_cannot_decide_and_a_decided_request_returns_a_flash_error_not_an_error_page(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $otherBoss = $this->staff(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $leave = $this->leave($emp);

        // Atasan tim lain: baris bukan wewenangnya, jawabannya kembali ke kotak masuk dengan pesan.
        $this->decide($otherBoss->user, 'leave', $leave->id)->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('error');
        $this->get(route('admin.mobile.persetujuan.show', ['leave', $leave->id]))->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('error');
        $this->assertSame('pending_manager', $leave->fresh()->status);

        // Pemutus kedua menekan setelah yang pertama selesai.
        $this->decide($boss->user, 'leave', $leave->id, 'reject', ['note' => 'Tidak']);
        $this->decide($boss->user, 'leave', $leave->id)->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('error');
        $this->assertSame('rejected', $leave->fresh()->status);

        // Salinan basi yang lolos dari daftar tetap ditolak model (kunci baris): pesan dari aturan domain.
        $overtime = $this->overtime($emp);
        OvertimeRequest::whereKey($overtime->id)->update(['status' => 'cancelled']);
        $this->decide($boss->user, 'overtime', $overtime->id)->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('error');
        $this->decide($boss->user, 'overtime', 999999)->assertRedirect(route('admin.mobile.persetujuan.index'))->assertSessionHas('error');
    }

    // --- Perjalanan dinas ----------------------------------------------------------------------------------------

    public function test_a_trip_is_decided_by_the_named_approver_with_a_money_confirmation(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $other = $this->user(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN);
        $trip = $this->trip($emp, $boss->user);

        $this->assertSame([], $this->keys($other));
        $this->actingAs($boss->user)->get(route('admin.mobile.persetujuan.show', ['trip', $trip->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('title', 'Dinas ke Makassar')->where('hero.value', 'Rp 1.000.000')->where('hero.label', 'Uang muka')->has('lines', 2)
            ->where('confirm', fn ($c) => str_contains($c, 'Rp 1.000.000')));

        $this->decide($boss->user, 'trip', $trip->id, 'reject', ['note' => 'Tunda dulu'])->assertSessionHas('success', 'Perjalanan dinas ditolak.');
        $this->assertSame('rejected', $trip->fresh()->status);

        $trip2 = $this->trip($emp, $boss->user);
        $this->decide($boss->user, 'trip', $trip2->id)->assertSessionHas('success', 'Perjalanan dinas disetujui.');
        $this->assertSame('approved', $trip2->fresh()->status);
        $this->assertSame(1, $emp->user->unreadNotifications()->where('data->title', 'Perjalanan dinas disetujui')->count());
    }

    public function test_finance_verifies_a_settlement_and_can_send_it_back_with_a_note(): void
    {
        $boss = $this->staff(Access::MANAJER);
        $emp = $this->staff(Access::KARYAWAN);
        $finance = $this->staff(Access::KEUANGAN);
        $trip = $this->trip($emp, $boss->user, true);
        $dates = $trip->days()->pluck('date')->map(fn ($d) => $d->toDateString())->all();
        $this->actingAs($emp->user)->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->image('nota.png')]])->assertSessionHasNoErrors();
        $this->put(route('admin.mobile.dinas.settlement.save', $trip), [
            'action' => 'submit', 'actual_hotel' => 280000, 'actual_meal' => 200000, 'settlement_note' => 'Sesuai nota',
            'days' => [['date' => $dates[0], 'act_transit' => 250000], ['date' => $dates[1], 'act_local' => 80000]],
        ])->assertSessionHasNoErrors();
        $trip->refresh();
        $this->assertSame('submitted', $trip->settlement_status);

        $this->assertSame(['settlement-'.$trip->id], $this->keys($finance->user));
        $this->assertSame([], $this->keys($boss->user), 'atasan penyetuju bukan pemeriksa Keuangan');
        $this->actingAs($finance->user)->get(route('admin.mobile.persetujuan.show', ['settlement', $trip->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'Rp 810.000')->where('decision.reject', 'Kembalikan'));

        $this->decide($finance->user, 'settlement', $trip->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($finance->user, 'settlement', $trip->id, 'reject', ['note' => 'Nota hotel kurang'])->assertSessionHas('success', 'Pertanggungjawaban dikembalikan ke pemohon.');
        $this->assertSame('draft', $trip->fresh()->settlement_status);

        $this->actingAs($emp->user)->put(route('admin.mobile.dinas.settlement.save', $trip), [
            'action' => 'submit', 'actual_hotel' => 280000, 'actual_meal' => 200000, 'settlement_note' => 'Nota dilampirkan',
            'days' => [['date' => $dates[0], 'act_transit' => 250000], ['date' => $dates[1], 'act_local' => 80000]],
        ])->assertSessionHasNoErrors();
        $this->decide($finance->user, 'settlement', $trip->id)->assertSessionHas('success', 'Pertanggungjawaban disetujui.');
        $this->assertSame('approved', $trip->fresh()->settlement_status);
    }

    // --- Penjualan, pembelian, keuangan --------------------------------------------------------------------------

    public function test_quotation_discount_levels_decide_who_sees_it_and_send_back_needs_a_note(): void
    {
        $manager = $this->user(Access::MANAJER);
        $director = $this->user(Access::DIREKTUR);
        $medium = $this->quote(8);
        $big = $this->quote(12);
        $sales = User::findOrFail($medium->owner_id);

        $this->assertSame(['quotation-'.$medium->id], $this->keys($manager));
        $this->assertEqualsCanonicalizing(['quotation-'.$big->id, 'quotation-'.$medium->id], $this->keys($director));
        $this->actingAs($sales)->get(route('admin.mobile.persetujuan.index'))->assertForbidden();
        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['quotation', $big->id]))->assertRedirect(route('admin.mobile.persetujuan.index'));

        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['quotation', $medium->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'Rp 920.000')->where('decision.reject', 'Kembalikan')->has('lines', 1)->where('confirm', fn ($c) => $c !== null));

        $this->decide($manager, 'quotation', $medium->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($manager, 'quotation', $medium->id, 'reject', ['note' => 'Turunkan diskon'])->assertSessionHas('success', 'Penawaran dikembalikan ke sales.');
        $this->assertSame(['draft', 'Turunkan diskon'], [$medium->fresh()->status, $medium->fresh()->approval_note]);
        $this->assertSame(1, $sales->unreadNotifications()->where('data->title', 'Penawaran dikembalikan')->count());

        $this->decide($director, 'quotation', $big->id)->assertSessionHas('success', 'Penawaran disetujui.');
        $this->assertSame(['approved', $director->id], [$big->fresh()->status, $big->fresh()->approved_by]);
    }

    public function test_a_managers_own_quotation_is_not_in_their_feed_but_in_their_peers(): void
    {
        $manager = $this->user(Access::MANAJER);
        $peer = $this->user(Access::MANAJER);
        $own = Quotation::create(['customer_id' => $this->customer()->id, 'owner_id' => $manager->id]);
        $own->lines()->create(['description' => 'USG 4D', 'qty' => 1, 'unit' => 'unit', 'unit_price' => 1000000, 'discount_pct' => 8, 'tax_rate' => 0]);
        $own->refresh()->submit($manager);

        $this->assertSame('pending_approval', $own->status);
        $this->assertSame([], $this->keys($manager));
        $this->assertSame(['quotation-'.$own->id], $this->keys($peer));
        $this->decide($manager, 'quotation', $own->id)->assertSessionHas('error');
        $this->assertSame('pending_approval', $own->fresh()->status);
    }

    public function test_a_foreign_currency_document_shows_its_own_currency(): void
    {
        $manager = $this->user(Access::MANAJER);
        $quote = $this->quote(8, ['currency' => 'USD', 'exchange_rate' => 16000]);

        $item = $this->inbox($manager)['feed']['items'][0];
        $this->assertSame('quotation-'.$quote->id, $item['key']);
        $this->assertSame('USD 920.000,00', $item['amount']);

        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['quotation', $quote->id]))->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'USD 920.000,00')->where('hero.sub', fn ($s) => str_contains($s, 'Rp 14.720.000.000')));
    }

    public function test_purchase_orders_are_approved_or_sent_back_by_someone_other_than_the_creator(): void
    {
        $manager = $this->user(Access::MANAJER);
        $creator = $this->user(Access::DIREKTUR);
        $order = $this->order();
        $own = $this->order($creator);

        $this->assertSame(['order-'.$order->id], $this->keys($creator), 'direktur tidak memutuskan pesanannya sendiri');
        $this->assertEqualsCanonicalizing(['order-'.$order->id, 'order-'.$own->id], $this->keys($manager));

        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['order', $order->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'Rp 1.000.000')->where('who', 'PT Medika Prima'));
        $this->decide($manager, 'order', $order->id, 'reject', ['note' => 'Cek harga'])->assertSessionHas('success', 'Pesanan dikembalikan ke pembuat.');
        $this->assertSame('draft', $order->fresh()->status);

        $this->decide($manager, 'order', $own->id)->assertSessionHas('success', 'Pesanan disetujui.');
        $this->assertSame(['approved', $manager->id], [$own->fresh()->status, $own->fresh()->approved_by]);
    }

    public function test_approving_a_supplier_payment_pays_the_bill_and_the_creator_cannot_decide_it(): void
    {
        $manager = $this->user(Access::MANAJER);
        $creatorWithRight = $this->user(Access::DIREKTUR);
        $payment = $this->payment($creatorWithRight);

        $this->assertSame([], $this->keys($creatorWithRight));
        $this->assertSame(['payment-'.$payment->id], $this->keys($manager));
        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['payment', $payment->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'Rp 400.000')->where('confirm', fn ($c) => str_contains($c, 'membayar')));

        $this->decide($manager, 'payment', $payment->id)->assertSessionHas('success', 'Pembayaran disetujui dan dibayarkan.');
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertEquals(400000.0, (float) SupplierBill::firstOrFail()->paid_total);
        $this->decide($manager, 'payment', $payment->id)->assertSessionHas('error');
        $this->assertEquals(400000.0, (float) SupplierBill::firstOrFail()->paid_total, 'dibayar sekali');

        $second = SupplierPayment::create(['supplier_id' => $payment->supplier_id, 'created_by' => $creatorWithRight->id]);
        $second->allocations()->create(['supplier_bill_id' => SupplierBill::firstOrFail()->id, 'amount' => 100000]);
        $this->decide($manager, 'payment', $second->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($manager, 'payment', $second->id, 'reject', ['note' => 'Dobel'])->assertSessionHas('success', 'Pembayaran dibatalkan.');
        $this->assertSame('cancelled', $second->fresh()->status);
    }

    public function test_vouchers_are_reviewed_on_mobile_and_signing_stays_on_the_full_site(): void
    {
        $manager = $this->user(Access::MANAJER);
        $director = $this->user(Access::DIREKTUR);
        $maker = $this->user(Access::KEUANGAN);
        $voucher = $this->voucher('submitted', $maker);
        $rejected = $this->voucher('submitted', $maker);
        $approved = $this->voucher('approved', $maker);
        $approved->update(['checker_id' => $manager->id]);

        $this->assertEqualsCanonicalizing(['voucher-'.$voucher->id, 'voucher-'.$rejected->id], $this->keys($manager));
        $this->assertSame([], $this->keys($maker));
        $keys = $this->keys($director);
        $this->assertContains('sign-'.$approved->id, $keys);
        $sign = collect($this->inbox($director)['feed']['items'])->firstWhere('key', 'sign-'.$approved->id);
        $this->assertTrue($sign['external']);
        $this->assertSame(route('admin.accounting.finance-vouchers.show', $approved), $sign['url']);
        $this->assertSame('Rp 750.000', $sign['amount']);
        $this->actingAs($director)->get('/admin/m/persetujuan/sign/'.$approved->id)->assertNotFound();

        $this->actingAs($manager)->get(route('admin.mobile.persetujuan.show', ['voucher', $voucher->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('hero.value', 'Rp 750.000')->has('lines', 1)->where('decision.reject', 'Tolak'));
        $this->decide($manager, 'voucher', $voucher->id)->assertSessionHas('success', 'Voucher disetujui.');
        $this->assertSame(['approved', $manager->id], [$voucher->fresh()->status, $voucher->fresh()->checker_id]);

        $this->decide($manager, 'voucher', $rejected->id, 'reject')->assertSessionHasErrors('note');
        $this->decide($manager, 'voucher', $rejected->id, 'reject', ['note' => 'Rekening salah'])->assertSessionHas('success', 'Voucher ditolak.');
        $this->assertSame('rejected', $rejected->fresh()->status);
        $this->assertSame('Rekening salah', $rejected->logs()->first()->note);
    }
}
