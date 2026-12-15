<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\PerformanceReview;
use App\Domain\Hr\Models\ReviewCycle;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Tests\TestCase;

/** Penilaian kinerja: SDM membuka siklus, atasan menilai bawahan, karyawan membaca dan menanggapi hasilnya. */
class PerformanceReviewTest extends TestCase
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
        Carbon::setTestNow('2026-12-15 10:00:00');
    }

    /** @param array<string, mixed> $attributes */
    private function staff(string $role, array $attributes = []): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name, 'join_date' => '2024-01-01', ...$attributes]);
    }

    private function open(User $hr): ReviewCycle
    {
        $this->actingAs($hr)->post(route('admin.hr.performance-cycles.store'), ['name' => 'Semester II 2026', 'period_start' => '2026-07-01', 'period_end' => '2026-12-31'])->assertSessionHasNoErrors();

        return ReviewCycle::sole();
    }

    /** @return array<string, mixed> */
    private function scores(int $n = 4): array
    {
        return ['scores' => array_fill_keys(array_keys(PerformanceReview::CRITERIA), $n), 'strengths' => 'Teliti', 'improvements' => 'Lebih cepat'];
    }

    public function test_opening_a_cycle_makes_one_sheet_per_employee_for_their_boss(): void
    {
        $hr = $this->staff(Access::SDM);
        $boss = $this->staff(Access::MANAJER);
        $a = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $this->staff(Access::KARYAWAN, ['status' => 'resigned']);

        $cycle = $this->open($hr->user);

        $this->assertSame(3, $cycle->reviews()->count(), 'karyawan yang sudah keluar tidak dinilai');
        $this->assertSame($boss->user_id, $cycle->reviews()->where('employee_id', $a->id)->value('reviewer_id'));
        $this->assertNull($cycle->reviews()->where('employee_id', $boss->id)->value('reviewer_id'), 'tanpa atasan: diisi SDM');
        $this->assertCount(1, $boss->user->fresh()->notifications);

        $this->actingAs($this->staff(Access::KARYAWAN)->user)->post(route('admin.hr.performance-cycles.store'), ['name' => 'x', 'period_start' => '2026-01-01', 'period_end' => '2026-06-30'])->assertForbidden();
        $this->actingAs($hr->user)->get(route('admin.hr.performance-cycles.index'))->assertOk();
        $this->get(route('admin.hr.performance-cycles.show', $cycle))->assertOk()->assertInertia(fn ($p) => $p->has('reviews', 3));
    }

    public function test_the_boss_scores_and_the_employee_reads_and_replies(): void
    {
        $hr = $this->staff(Access::SDM);
        $boss = $this->staff(Access::MANAJER);
        $other = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $review = $this->open($hr->user)->reviews()->where('employee_id', $me->id)->sole();

        // Karyawan belum boleh membuka lembarnya sebelum dinilai; atasan lain tidak melihatnya sama sekali.
        $this->actingAs($me->user)->get(route('admin.mobile.penilaian.show', $review))->assertNotFound();
        $this->actingAs($other->user)->post(route('admin.mobile.penilaian.submit', $review), $this->scores())->assertNotFound();

        $this->actingAs($boss->user)->get(route('admin.mobile.penilaian.index'))->assertOk()->assertInertia(fn ($p) => $p->has('todo', 1));
        $this->get(route('admin.mobile.penilaian.show', $review))->assertOk()->assertInertia(fn ($p) => $p->where('can_submit', true));
        $this->post(route('admin.mobile.penilaian.submit', $review), ['scores' => ['quality' => 4]])->assertSessionHasErrors();
        $this->post(route('admin.mobile.penilaian.submit', $review), ['scores' => [...$this->scores()['scores'], 'quality' => 6]])->assertSessionHasErrors('scores.quality');
        $this->post(route('admin.mobile.penilaian.submit', $review), $this->scores(4))->assertSessionHas('success');
        $this->post(route('admin.mobile.penilaian.submit', $review), $this->scores(5))->assertSessionHas('error'); // sudah dinilai

        $review->refresh();
        $this->assertSame(4.0, $review->average);
        $this->assertSame('submitted', $review->status);
        $this->assertCount(1, $me->user->fresh()->notifications);

        $this->actingAs($me->user)->get(route('admin.mobile.home'))->assertInertia(fn ($p) => $p->where('reviews.count', 1));
        $this->get(route('admin.mobile.penilaian.show', $review))->assertOk()->assertInertia(fn ($p) => $p->where('can_ack', true)->where('review.average', 4)->where('review.strengths', 'Teliti'));
        $this->post(route('admin.mobile.penilaian.ack', $review), ['reply' => 'Terima kasih, siap'])->assertSessionHas('success');
        $this->post(route('admin.mobile.penilaian.ack', $review), [])->assertSessionHas('error');
        $this->assertSame(['acknowledged', 'Terima kasih, siap'], [$review->fresh()->status, $review->fresh()->reply]);
        $this->get(route('admin.mobile.home'))->assertInertia(fn ($p) => $p->where('reviews.count', 0));
    }

    public function test_a_closed_cycle_takes_no_more_scores_and_sheets_without_a_boss_go_to_hr(): void
    {
        $hr = $this->staff(Access::SDM);
        $boss = $this->staff(Access::MANAJER);
        $me = $this->staff(Access::KARYAWAN, ['manager_id' => $boss->id]);
        $cycle = $this->open($hr->user);

        // Lembar atasan sendiri tidak punya atasan: SDM yang mengisinya.
        $bossSheet = $cycle->reviews()->where('employee_id', $boss->id)->sole();
        $this->actingAs($hr->user)->post(route('admin.mobile.penilaian.submit', $bossSheet), $this->scores())->assertSessionHas('success');

        $this->post(route('admin.hr.performance-cycles.close', $cycle))->assertSessionHas('success');
        $this->post(route('admin.hr.performance-cycles.close', $cycle))->assertSessionHas('error');
        $sheet = $cycle->reviews()->where('employee_id', $me->id)->sole();
        $this->actingAs($boss->user)->post(route('admin.mobile.penilaian.submit', $sheet), $this->scores())->assertSessionHas('error');
        $this->assertSame('pending', $sheet->fresh()->status);
    }
}
