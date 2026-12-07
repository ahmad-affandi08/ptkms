<?php

namespace Tests\Feature;

use App\Domain\Accounting\Models\FinanceVoucher;
use App\Domain\Accounting\Support\Chart;
use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\BusinessTrip;
use App\Domain\Hr\Models\Employee;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Pertanggungjawaban perjalanan dinas: biaya sebenarnya, bukti, verifikasi Keuangan, selisih, dan voucher kekurangan. */
class TripSettlementTest extends TestCase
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

    /** @return array{0: Employee, 1: User, 2: User} pemohon, atasan, Keuangan */
    private function cast(): array
    {
        $boss = User::factory()->withRole(Access::MANAJER)->create(['is_active' => true]);
        $user = User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]);
        $requester = Employee::factory()->create(['user_id' => $user->id, 'full_name' => 'Wahyu Ramadhan']);

        return [$requester, $boss, User::factory()->withRole(Access::KEUANGAN)->create(['is_active' => true])];
    }

    /** Perjalanan yang sudah selesai kemarin dan disetujui: uang muka 1.000.000 (biaya harian 400.000 + hotel 300.000 + makan 300.000). */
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
    private function settlementPayload(BusinessTrip $trip, array $first, array $second, float $hotel, float $meal, string $action = 'submit'): array
    {
        $dates = $trip->days()->pluck('date')->map(fn ($d) => $d->toDateString())->all();

        return ['action' => $action, 'actual_hotel' => $hotel, 'actual_meal' => $meal, 'settlement_note' => 'Sesuai nota', 'days' => [['date' => $dates[0], ...$first], ['date' => $dates[1], ...$second]]];
    }

    private function receipt(BusinessTrip $trip, User $owner): void
    {
        $this->actingAs($owner)->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->image('struk.png')]])->assertSessionHasNoErrors();
    }

    public function test_settlement_opens_only_for_the_owner_after_the_trip_ends(): void
    {
        [$requester, $boss] = $this->cast();
        $ongoing = $this->approvedTrip($requester, $boss, 2);
        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.settlement.edit', $ongoing))->assertForbidden();

        $done = $this->approvedTrip($requester, $boss, -1);
        $this->actingAs($requester->user)->get(route('admin.hr.business-trips.settlement.edit', $done))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('values.actual_hotel', 300000)->where('values.days.0.act_transit', 300000)->where('values.days.1.act_local', 100000));
        $this->actingAs($boss)->get(route('admin.hr.business-trips.settlement.edit', $done))->assertForbidden();
    }

    public function test_the_balance_is_calculated_on_the_server_and_receipts_are_required_to_submit(): void
    {
        [$requester, $boss] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);
        $this->actingAs($requester->user);

        // Draf boleh tanpa bukti; angka dari klien selain biaya diabaikan.
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), [...$this->settlementPayload($trip, ['act_transit' => 250000], ['act_local' => 80000], 280000, 200000, 'draft'), 'settlement_balance' => 999])->assertSessionHasNoErrors();
        $fresh = $trip->fresh();
        $this->assertSame('draft', $fresh->settlement_status);
        $this->assertSame(330000.0, $fresh->actual_days_total);
        $this->assertSame(810000.0, $fresh->actual_total);
        $this->assertSame(190000.0, $fresh->settlement_balance, 'uang muka 1.000.000 dikurangi 810.000');

        // Kirim tanpa bukti ditolak; setelah bukti diunggah berhasil.
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_transit' => 250000], ['act_local' => 80000], 280000, 200000))->assertSessionHas('error');
        $this->assertSame('draft', $trip->fresh()->settlement_status);
        $this->receipt($trip, $requester->user);
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_transit' => 250000], ['act_local' => 80000], 280000, 200000))->assertSessionHasNoErrors();
        $this->assertSame('submitted', $trip->fresh()->settlement_status);

        // Sudah dikirim: tidak bisa diubah lagi oleh pemohon.
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, [], [], 0, 0))->assertForbidden();
    }

    public function test_finance_approves_or_returns_and_the_owner_cannot_review_alone(): void
    {
        [$requester, $boss, $finance] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);
        $this->receipt($trip, $requester->user);
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_transit' => 300000], ['act_local' => 100000], 300000, 300000));

        $this->post(route('admin.hr.business-trips.settlement.approve', $trip))->assertForbidden();
        $this->actingAs($boss)->post(route('admin.hr.business-trips.settlement.approve', $trip))->assertForbidden();

        $this->actingAs($finance)->post(route('admin.hr.business-trips.settlement.reject', $trip), ['note' => ''])->assertSessionHasErrors('note');
        $this->post(route('admin.hr.business-trips.settlement.reject', $trip), ['note' => 'Nota hotel kurang jelas'])->assertSessionHasNoErrors();
        $this->assertSame('draft', $trip->fresh()->settlement_status);
        $this->assertSame('Nota hotel kurang jelas', $trip->fresh()->settlement_review_note);

        $this->actingAs($requester->user)->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_transit' => 300000], ['act_local' => 100000], 300000, 300000))->assertSessionHasNoErrors();
        $this->actingAs($finance)->post(route('admin.hr.business-trips.settlement.approve', $trip), ['note' => 'OK'])->assertSessionHasNoErrors();
        $this->assertSame('approved', $trip->fresh()->settlement_status);
        $this->assertSame(0.0, $trip->fresh()->settlement_balance);
        $this->post(route('admin.hr.business-trips.settlement.approve', $trip))->assertSessionHas('error'); // klik ganda
    }

    public function test_a_shortfall_becomes_one_draft_voucher_and_a_surplus_does_not(): void
    {
        [$requester, $boss, $finance] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);
        $this->receipt($trip, $requester->user);
        $this->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_transit' => 500000], ['act_local' => 200000, 'act_other' => 25000, 'act_other_label' => 'Materai'], 350000, 300000));
        $this->actingAs($finance)->post(route('admin.hr.business-trips.settlement.approve', $trip));

        $this->assertSame(1375000.0, $trip->fresh()->actual_total);
        $this->assertSame(-375000.0, $trip->fresh()->settlement_balance);

        $this->post(route('admin.hr.business-trips.settlement.voucher', $trip))->assertRedirect();
        $voucher = FinanceVoucher::sole();
        $this->assertEquals(375000.0, (float) $voucher->total_amount);
        $this->assertSame(['6300'], $voucher->items->pluck('acc_no')->unique()->values()->all());
        $this->assertSame($voucher->id, $trip->fresh()->settlement_voucher_id);
        $this->post(route('admin.hr.business-trips.settlement.voucher', $trip))->assertSessionHas('error');
        $this->assertSame(1, FinanceVoucher::count());

        $other = $this->approvedTrip($requester, $boss);
        $this->receipt($other, $requester->user);
        $this->put(route('admin.hr.business-trips.settlement.update', $other), $this->settlementPayload($other, ['act_transit' => 100000], ['act_local' => 50000], 100000, 100000));
        $this->actingAs($finance)->post(route('admin.hr.business-trips.settlement.approve', $other));
        $this->assertSame(650000.0, $other->fresh()->settlement_balance);
        $this->post(route('admin.hr.business-trips.settlement.voucher', $other))->assertSessionHas('error');
    }

    public function test_receipts_are_private_and_validated(): void
    {
        [$requester, $boss, $finance] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);
        $this->actingAs($requester->user);

        $this->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->createWithContent('x.html', '<script>alert(1)</script>')]])->assertSessionHasErrors('files.0');
        $this->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->create('besar.pdf', 6000, 'application/pdf')]])->assertSessionHasErrors('files.0');
        $this->receipt($trip, $requester->user);
        $media = $trip->getFirstMedia('receipts');
        $this->assertNotNull($media);

        $this->get(route('admin.hr.business-trips.receipts.show', [$trip, $media->id]))->assertOk();
        $this->actingAs($finance)->get(route('admin.hr.business-trips.receipts.show', [$trip, $media->id]))->assertOk();
        $this->actingAs($boss)->get(route('admin.hr.business-trips.receipts.show', [$trip, $media->id]))->assertForbidden();
        $this->actingAs(User::factory()->withRole(Access::KARYAWAN)->create())->get(route('admin.hr.business-trips.receipts.show', [$trip, $media->id]))->assertNotFound(); // di luar cakupan pengajuan

        $this->actingAs($requester->user)->delete(route('admin.hr.business-trips.receipts.destroy', [$trip, $media->id]))->assertSessionHasNoErrors();
        $this->assertCount(0, $trip->fresh()->getMedia('receipts'));
    }

    public function test_at_most_twenty_receipts_per_trip(): void
    {
        [$requester, $boss] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);
        $this->actingAs($requester->user);

        $this->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => array_map(fn ($i) => UploadedFile::fake()->image("s$i.png"), range(1, 20))])->assertSessionHasNoErrors();
        $this->post(route('admin.hr.business-trips.receipts.store', $trip), ['files' => [UploadedFile::fake()->image('lagi.png')]])->assertSessionHas('error');
        $this->assertCount(20, $trip->fresh()->getMedia('receipts'));
    }

    public function test_the_other_label_is_required_for_other_costs(): void
    {
        [$requester, $boss] = $this->cast();
        $trip = $this->approvedTrip($requester, $boss);

        $this->actingAs($requester->user)->put(route('admin.hr.business-trips.settlement.update', $trip), $this->settlementPayload($trip, ['act_other' => 5000], [], 0, 0, 'draft'))->assertSessionHasErrors('days.0.act_other_label');
    }
}
