<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Support\Staff;
use App\Domain\Hr\Support\TripSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/** Perjalanan dinas: pengajuan, hitungan uang muka di server, persetujuan dua tahap, akses, voucher pencairan, PDF, dan pengaturan. */
class BusinessTripTest extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    /** HTML terakhir yang dikirim ke Chrome palsu. */
    private string $printed = '';

    protected function setUp(): void
    {
        parent::setUp();
        $this->app->register(HrServiceProvider::class);
        $this->withoutVite();
        $this->app['router']->getRoutes()->refreshNameLookups();
        $this->app['router']->getRoutes()->refreshActionLookups();
        config(['services.chrome_path' => '/bin/chrome-palsu']);
        Process::fake(function (PendingProcess $process) {
            $args = collect((array) $process->command);
            $this->printed = (string) file_get_contents(substr((string) $args->last(), strlen('file://')));
            file_put_contents(substr((string) $args->first(fn ($a) => str_starts_with((string) $a, '--print-to-pdf=')), strlen('--print-to-pdf=')), '%PDF-palsu');

            return Process::result('');
        });
    }

    private function staff(string $role = '', array $attributes = [], string ...$permissions): Employee
    {
        $user = User::factory()->withRole($role, ...$permissions)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, ...$attributes]);
    }

    /** @return array{0: Employee, 1: User, 2: User} pemohon, atasan 1, atasan 2 */
    private function cast(): array
    {
        $first = User::factory()->withRole(Access::MANAJER)->create(['is_active' => true, 'name' => 'Bu Manajer']);
        $final = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true, 'name' => 'Pak Direktur']);
        $requester = $this->staff(Access::KARYAWAN, ['manager_id' => Employee::factory()->create(['user_id' => $first->id])->id, 'full_name' => 'Wahyu Ramadhan', 'job_title' => 'Commercial Service']);

        return [$requester, $first, $final];
    }

    /** Pengajuan seperti formulir Wahyu: 4 hari, total uang muka 3.828.588. */
    private function payload(User $first, ?User $final, array $over = []): array
    {
        $d = fn (int $n) => today()->addDays($n)->toDateString();
        $day = fn (int $n, array $more = []) => ['date' => $d($n), 'city' => 'Makassar', 'customer' => 'RSUP Kemenkes CPI', 'device' => 'GE 9100cNXT', 'purpose' => 'Pasang flow sensor', ...$more];

        return [
            'action' => 'submit', 'depart_on' => $d(0), 'return_on' => $d(3), 'origin_city' => 'Sidoarjo', 'divisions' => ['sales', 'service'], 'types' => [7, 9], 'type_other' => 'Pasang part dan pemberkasan',
            'transport' => ['plane', 'travel'], 'ticket_destination' => 'Juanda', 'go_date' => $d(0), 'go_time' => '08:55', 'back_date' => $d(3), 'back_time' => '18:00', 'baggage_kg' => 1,
            'hotel_nights' => 3, 'hotel_rate' => 178000, 'hotel_by_office' => false, 'meal_days' => 4, 'meal_rate' => 100000,
            'pay_method' => 'transfer', 'bank_name' => 'BCA', 'account_name' => 'Wahyu Ramadhan', 'account_no' => '1234567890',
            'approver1_id' => $first->id, 'approver2_id' => $final?->id, 'notes' => 'Bawa dokumen tagihan',
            'days' => [
                $day(0, ['cost_transit' => 1173200, 'cost_local' => 261500, 'cost_other' => 23400, 'other_label' => 'Materai']),
                $day(1, ['cost_local' => 16000]),
                $day(2, ['cost_local' => 16000]),
                $day(3, ['cost_transit' => 1326088, 'cost_local' => 78400]),
            ],
            ...$over,
        ];
    }

    private function file(Employee $employee, User $first, ?User $final, array $over = []): BusinessTrip
    {
        $this->actingAs($employee->user)->post(route('admin.hr.business-trips.store'), $this->payload($first, $final, $over))->assertSessionHasNoErrors();

        return BusinessTrip::latest('id')->firstOrFail();
    }

    public function test_the_total_advance_is_calculated_on_the_server_from_the_daily_rows(): void
    {
        [$requester, $first, $final] = $this->cast();
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.store'), $this->payload($first, $final, ['total_advance' => 1, 'days_total' => 1]))->assertSessionHasNoErrors();

        $trip = BusinessTrip::sole();
        $this->assertSame('pending_1', $trip->status);
        $this->assertMatchesRegularExpression('#^001/PD/KMS/[IVX]+/\d{4}$#', (string) $trip->number);
        $this->assertSame(2894588.0, $trip->days_total);
        $this->assertSame(534000.0, $trip->hotel_total);
        $this->assertSame(400000.0, $trip->meal_total);
        $this->assertSame(3828588.0, $trip->total_advance, 'angka dari klien diabaikan');
        $this->assertSame(4, $trip->days()->count());
        $this->assertSame('Makassar', $trip->destinationLabel());
        $this->assertSame('1234567890', $trip->account_no);
        $this->assertStringNotContainsString('1234567890', (string) $trip->getRawOriginal('account_no'), 'rekening terenkripsi di database');
    }

    public function test_a_draft_can_be_saved_edited_and_submitted_later(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final, ['action' => 'draft']);
        $this->assertSame('draft', $trip->status);
        $this->assertNull($trip->number);

        $this->put(route('admin.hr.business-trips.update', $trip), $this->payload($first, $final, ['action' => 'draft', 'meal_days' => 2]))->assertSessionHasNoErrors();
        $this->assertSame(200000.0, $trip->fresh()->meal_total);

        $this->post(route('admin.hr.business-trips.submit', $trip))->assertSessionHasNoErrors();
        $this->assertSame('pending_1', $trip->fresh()->status);
        $this->assertNotNull($trip->fresh()->number);

        // Sudah dikirim: tidak bisa diubah lagi oleh pemohon.
        $this->put(route('admin.hr.business-trips.update', $trip), $this->payload($first, $final))->assertForbidden();
    }

    public function test_validation_rules_follow_the_form(): void
    {
        [$requester, $first, $final] = $this->cast();
        $this->actingAs($requester->user);
        $post = fn (array $over) => $this->post(route('admin.hr.business-trips.store'), $this->payload($first, $final, $over));

        $post(['types' => [5], 'so_number' => ''])->assertSessionHasErrors('so_number');
        $post(['types' => [5], 'so_number' => 'SO-123'])->assertSessionHasNoErrors();
        $post(['hotel_rate' => 900000])->assertSessionHasErrors('hotel_note');
        $post(['hotel_rate' => 900000, 'hotel_note' => 'Hanya satu hotel dekat RS'])->assertSessionHasNoErrors();
        $post(['divisions' => []])->assertSessionHasErrors('divisions');
        $post(['approver1_id' => null])->assertSessionHasErrors('approver1_id');
        $post(['approver1_id' => $requester->user_id])->assertSessionHasErrors('approver1_id');
        $post(['approver1_id' => User::factory()->withRole(Access::KARYAWAN)->create()->id])->assertSessionHasErrors('approver1_id');
        $post(['approver2_id' => $first->id])->assertSessionHasErrors('approver2_id');
        $post(['return_on' => today()->subDay()->toDateString()])->assertSessionHasErrors('return_on');
        $post(['depart_on' => today()->subDays(40)->toDateString(), 'return_on' => today()->subDays(37)->toDateString()])->assertSessionHasErrors('depart_on');
        $post(['days' => [[...$this->payload($first, $final)['days'][0], 'date' => today()->addDays(30)->toDateString()]]])->assertSessionHasErrors('days.0.date');
        $post(['days' => [[...$this->payload($first, $final)['days'][0], 'cost_other' => 5000, 'other_label' => '']]])->assertSessionHasErrors('days.0.other_label');
        $post(['pay_method' => 'transfer', 'account_no' => ''])->assertSessionHasErrors('account_no');
        $post(['pay_method' => 'cash', 'bank_name' => '', 'account_name' => '', 'account_no' => ''])->assertSessionHasNoErrors();
        $this->assertNull(BusinessTrip::latest('id')->first()->account_no, 'tunai tidak menyimpan rekening');
    }

    public function test_only_active_staff_can_file(): void
    {
        [, $first, $final] = $this->cast();
        $outsider = User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true]);

        $this->actingAs($outsider)->post(route('admin.hr.business-trips.store'), $this->payload($first, $final))->assertForbidden();
        $this->get(route('admin.hr.business-trips.create'))->assertForbidden();
    }

    public function test_two_step_approval_moves_through_both_approvers_and_notifies_finance(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final);

        // Bukan giliran atasan kedua, dan pemohon tidak bisa menyetujui sendiri.
        $this->actingAs($final)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHas('error');
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.approve', $trip))->assertForbidden();
        $this->assertSame('pending_1', $trip->fresh()->status);

        $this->actingAs($first)->post(route('admin.hr.business-trips.approve', $trip), ['note' => 'Silakan'])->assertSessionHasNoErrors();
        $this->assertSame('pending_2', $trip->fresh()->status);
        $this->assertSame('Silakan', $trip->fresh()->step1_note);
        $this->assertSame(1, Staff::pendingTrips($final));
        $this->assertSame(0, Staff::pendingTrips($first));

        $this->actingAs($first)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHas('error');
        $this->actingAs($final)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHasNoErrors();
        $this->assertSame('approved', $trip->fresh()->status);
        $this->assertNotNull($trip->fresh()->step2_at);
    }

    public function test_a_single_approver_finishes_the_approval_and_a_stale_copy_cannot_decide_twice(): void
    {
        [$requester, $first] = $this->cast();
        $trip = $this->file($requester, $first, null);
        $stale = BusinessTrip::findOrFail($trip->id);

        $this->actingAs($first)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHasNoErrors();
        $this->assertSame('approved', $trip->fresh()->status);

        $this->expectException(DomainException::class);
        $stale->reject($first, 'terlambat'); // salinan basi masih mengira pending_1
    }

    public function test_rejection_needs_a_reason_and_the_requester_can_fix_and_resubmit(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final);

        $this->actingAs($first)->post(route('admin.hr.business-trips.reject', $trip), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.hr.business-trips.reject', $trip), ['note' => 'Hotel terlalu mahal'])->assertSessionHasNoErrors();
        $this->assertSame('rejected', $trip->fresh()->status);
        $this->assertSame('Hotel terlalu mahal', $trip->fresh()->reject_note);

        $this->actingAs($requester->user)->put(route('admin.hr.business-trips.update', $trip), $this->payload($first, $final, ['hotel_rate' => 150000]))->assertSessionHasNoErrors();
        $fresh = $trip->fresh();
        $this->assertSame('pending_1', $fresh->status);
        $this->assertNull($fresh->reject_note);
        $this->assertSame(450000.0, $fresh->hotel_total);
    }

    public function test_visibility_follows_ownership_approver_and_the_view_all_permission(): void
    {
        [$requester, $first, $final] = $this->cast();
        $draft = $this->file($requester, $first, $final, ['action' => 'draft']);
        $sent = $this->file($requester, $first, $final);
        $other = $this->staff(Access::KARYAWAN);
        $hr = $this->staff(Access::SDM);

        $this->actingAs($other->user)->get(route('admin.hr.business-trips.show', $sent))->assertNotFound();
        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.show', $draft))->assertOk();
        $this->actingAs($first)->get(route('admin.hr.business-trips.show', $draft))->assertNotFound();   // draf belum dikirim
        $this->get(route('admin.hr.business-trips.show', $sent))->assertOk();
        $this->actingAs($hr->user)->get(route('admin.hr.business-trips.show', $sent))->assertOk();

        $this->actingAs($other->user)->get(route('admin.hr.business-trips.index'))->assertInertia(fn (Assert $p) => $p->where('table.meta.total', 0));
        $this->actingAs($hr->user)->get(route('admin.hr.business-trips.index'))->assertInertia(fn (Assert $p) => $p->where('table.meta.total', 2));
        $this->actingAs($first)->get(route('admin.hr.business-trips.index'))->assertInertia(fn (Assert $p) => $p->where('table.meta.total', 1));
    }

    public function test_the_account_number_is_shown_only_to_the_owner_and_finance_or_hr(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final);

        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.show', $trip))->assertInertia(fn (Assert $p) => $p->where('trip.account_no', '1234567890'));
        $this->actingAs($first)->get(route('admin.hr.business-trips.show', $trip))->assertInertia(fn (Assert $p) => $p->where('trip.account_no', null));
        $this->actingAs($this->staff(Access::KEUANGAN)->user)->get(route('admin.hr.business-trips.show', $trip))->assertInertia(fn (Assert $p) => $p->where('trip.account_no', '1234567890'));
    }

    public function test_the_audit_log_never_records_the_account_number(): void
    {
        [$requester, $first, $final] = $this->cast();
        $this->file($requester, $first, $final);

        $logged = Activity::where('subject_type', 'business_trip')->get()->map(fn ($a) => json_encode($a->properties))->implode(' ');
        $this->assertStringContainsString('origin_city', $logged);
        $this->assertStringNotContainsString('account_no', $logged);
        $this->assertStringNotContainsString('1234567890', $logged);
    }

    public function test_finance_turns_an_approved_trip_into_a_draft_voucher_once(): void
    {
        Chart::ensure();
        [$requester, $first] = $this->cast();
        $trip = $this->file($requester, $first, null);
        $finance = $this->staff(Access::KEUANGAN)->user;

        $this->actingAs($finance)->post(route('admin.hr.business-trips.voucher', $trip))->assertSessionHas('error'); // belum disetujui
        $this->actingAs($first)->post(route('admin.hr.business-trips.approve', $trip));

        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.voucher', $trip))->assertForbidden();
        $this->actingAs($finance)->post(route('admin.hr.business-trips.voucher', $trip))->assertRedirect();

        $voucher = FinanceVoucher::sole();
        $this->assertSame('draft', $voucher->status);
        $this->assertSame($finance->id, $voucher->maker_id);
        $this->assertSame('Wahyu Ramadhan', $voucher->pay_to);
        $this->assertEquals(3828588.0, (float) $voucher->total_amount);
        $this->assertSame(['6300'], $voucher->items->pluck('acc_no')->unique()->values()->all());
        $this->assertSame($voucher->id, $trip->fresh()->finance_voucher_id);
        $this->assertStringContainsString('tiga juta delapan ratus dua puluh delapan ribu lima ratus delapan puluh delapan rupiah', (string) $voucher->amount_in_words);

        // Klik ganda: voucher kedua tidak terbentuk, dan pengajuan tidak bisa dibatalkan setelah uang muka diproses.
        $this->post(route('admin.hr.business-trips.voucher', $trip))->assertSessionHas('error');
        $this->assertSame(1, FinanceVoucher::count());
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.cancel', $trip))->assertSessionHas('error');
    }

    public function test_cancel_is_for_the_owner_before_the_money_is_paid(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final);

        $this->actingAs($this->staff(Access::KARYAWAN)->user)->post(route('admin.hr.business-trips.cancel', $trip))->assertNotFound();
        $this->actingAs($requester->user)->post(route('admin.hr.business-trips.cancel', $trip))->assertSessionHasNoErrors();
        $this->assertSame('cancelled', $trip->fresh()->status);
        $this->actingAs($first)->post(route('admin.hr.business-trips.approve', $trip))->assertSessionHas('error');
    }

    public function test_the_pdf_has_the_form_content_and_hides_the_account_from_other_viewers(): void
    {
        [$requester, $first, $final] = $this->cast();
        $trip = $this->file($requester, $first, $final);

        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.pdf', $trip))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        foreach (['FORM PENGAJUAN PERJALANAN DINAS', 'Wahyu Ramadhan', 'Commercial Service', 'Makassar', 'RSUP Kemenkes CPI', 'Juanda', '3.828.588', '2.894.588', '534.000', 'Materai', '1234567890', 'Bu Manajer', 'Pak Direktur'] as $text) {
            $this->assertStringContainsString($text, $this->printed);
        }
        $this->assertDoesNotMatchRegularExpression('/#(b83336|e06a1a|367a2f|c4500f|f3f1ee)/i', $this->printed, 'dokumen cetak hitam putih');

        $this->actingAs($first)->get(route('admin.hr.business-trips.pdf', $trip))->assertOk();
        $this->assertStringNotContainsString('1234567890', $this->printed);
    }

    public function test_settings_set_the_defaults_and_the_form_uses_them(): void
    {
        [$requester] = $this->cast();
        $hr = $this->staff(Access::SDM)->user;
        $director = User::factory()->withRole(Access::DIREKTUR)->create(['is_active' => true]);

        $this->actingAs($requester->user)->get(route('admin.hr.trip-settings.edit'))->assertForbidden();
        $this->actingAs($hr)->put(route('admin.hr.trip-settings.update'), ['meal_rate' => 125000, 'hotel_cap' => 700000, 'final_approver_id' => $director->id, 'back_days' => 10, 'max_days' => 20])->assertSessionHasNoErrors();
        $this->assertSame(125000, TripSettings::get('meal_rate'));
        $this->actingAs($hr)->put(route('admin.hr.trip-settings.update'), ['meal_rate' => 125000, 'hotel_cap' => 700000, 'final_approver_id' => User::factory()->create()->id, 'back_days' => 10, 'max_days' => 20])->assertSessionHasErrors('final_approver_id');

        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.create'))->assertInertia(fn (Assert $p) => $p
            ->where('values.meal_rate', 125000)->where('rules.hotel_cap', 700000)->where('values.approver1_id', (string) $requester->manager->user_id)
            ->where('values.approver2_id', (string) $director->id));
    }

    public function test_defaults_apply_without_saved_settings(): void
    {
        $this->assertSame([], Setting::get('trip'));
        $this->assertSame(100000, TripSettings::get('meal_rate'));
        $this->assertSame(600000, TripSettings::get('hotel_cap'));
    }

    public function test_the_menu_and_dashboard_show_pending_trips_to_the_approver(): void
    {
        [$requester, $first, $final] = $this->cast();
        $this->file($requester, $first, $final);

        $this->actingAs($first)->get(route('admin.dashboard'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('admin.nav', fn ($nav) => collect($nav)->flatMap(fn ($g) => $g['items'])->contains(fn ($i) => $i['label'] === 'Perjalanan Dinas' && $i['badge'] === 1)));
    }
}
