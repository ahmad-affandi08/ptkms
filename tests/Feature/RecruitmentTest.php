<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Candidate;
use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\JobOpening;
use App\Domain\Hr\Models\OnboardingTask;
use App\Domain\Hr\Models\WorkLocation;
use App\Domain\Hr\Models\WorkSchedule;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Rekrutmen: lowongan, kandidat per tahap, penerimaan yang membuat karyawan, dan daftar onboarding. */
class RecruitmentTest extends TestCase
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
    }

    private function hr(): User
    {
        return User::factory()->withRole(Access::SDM)->create(['is_active' => true]);
    }

    public function test_a_candidate_walks_the_pipeline_and_becomes_an_employee_with_a_checklist(): void
    {
        $office = WorkLocation::create(['name' => 'Kantor Pusat', 'latitude' => -6.2, 'longitude' => 106.8]);
        $hr = $this->actingAs($this->hr());
        $boss = Employee::factory()->create(['full_name' => 'Ir. Atasan']);
        $hr->post(route('admin.hr.recruitment.store'), ['title' => 'Teknisi Alkes', 'headcount' => 2, 'supervisor_id' => $boss->id])->assertSessionHasNoErrors();
        $hr->post(route('admin.hr.recruitment.store'), ['title' => 'X', 'headcount' => 1, 'supervisor_id' => 99999])->assertSessionHasErrors('supervisor_id');
        $opening = JobOpening::sole();
        $this->assertSame($boss->id, $opening->supervisor_id);
        $hr->post(route('admin.hr.recruitment.candidates.store', $opening), ['name' => 'Budi Santoso', 'phone' => '0812', 'expected_salary' => 6000000])->assertSessionHasNoErrors();
        $candidate = Candidate::sole();
        $this->assertSame('applied', $candidate->stage);

        // Belum di tahap penawaran: belum bisa diterima.
        $hr->post(route('admin.hr.recruitment.candidates.hire', $candidate), ['join_date' => '2027-01-04', 'employment_status' => 'probation'])->assertSessionHas('error');

        foreach (['screening', 'interview', 'offer'] as $stage) {
            $hr->post(route('admin.hr.recruitment.candidates.advance', $candidate))->assertSessionHas('success');
            $this->assertSame($stage, $candidate->fresh()->stage);
        }
        $hr->post(route('admin.hr.recruitment.candidates.advance', $candidate))->assertSessionHas('error');

        $hr->post(route('admin.hr.recruitment.candidates.hire', $candidate), ['join_date' => '2027-01-04', 'employment_status' => 'probation'])->assertRedirect();
        $employee = Employee::where('full_name', 'Budi Santoso')->sole();
        $this->assertSame(['Teknisi Alkes', 'probation', '2027-01-04'], [$employee->job_title, $employee->employment_status, $employee->join_date?->toDateString()]);
        $this->assertSame(count(OnboardingTask::TEMPLATE), $employee->onboardingTasks()->count());
        $this->assertSame($boss->id, $employee->manager_id); // atasan dari lowongan ikut ke data karyawan
        // Jadwal bawaan dan satu-satunya lokasi aktif langsung terisi supaya bisa absen di hari pertama.
        $this->assertSame([WorkSchedule::default()?->id, $office->id], [$employee->work_schedule_id, $employee->work_location_id]);
        $this->assertTrue($employee->onboardingTasks()->where('title', 'like', 'Buat akun login%')->exists());
        $this->assertSame(['hired', $employee->id], [$candidate->fresh()->stage, $candidate->fresh()->employee_id]);

        // Diterima dua kali tidak membuat karyawan ganda.
        $hr->post(route('admin.hr.recruitment.candidates.hire', $candidate), ['join_date' => '2027-01-04', 'employment_status' => 'probation'])->assertSessionHas('error');
        $this->assertSame(1, Employee::where('full_name', 'Budi Santoso')->count());

        $task = $employee->onboardingTasks()->orderBy('sort')->first();
        $hr->post(route('admin.hr.onboarding.toggle', $task))->assertRedirect();
        $this->assertNotNull($task->fresh()->done_at);
        $hr->post(route('admin.hr.onboarding.toggle', $task));
        $this->assertNull($task->fresh()->done_at);
        $hr->get(route('admin.hr.onboarding.index'))->assertOk()->assertInertia(fn ($p) => $p->has('employees', 1));
    }

    public function test_rejecting_needs_a_reason_and_a_closed_opening_takes_no_candidates(): void
    {
        $hr = $this->actingAs($this->hr());
        $opening = JobOpening::create(['title' => 'Admin', 'headcount' => 1]);
        $candidate = $opening->candidates()->create(['name' => 'Sari']);

        $hr->post(route('admin.hr.recruitment.candidates.reject', $candidate), [])->assertSessionHasErrors('reason');
        $hr->post(route('admin.hr.recruitment.candidates.reject', $candidate), ['reason' => 'Gaji tidak cocok'])->assertSessionHas('success');
        $this->assertSame('rejected', $candidate->fresh()->stage);
        $hr->post(route('admin.hr.recruitment.candidates.reject', $candidate), ['reason' => 'lagi'])->assertSessionHas('error');
        $hr->post(route('admin.hr.recruitment.candidates.advance', $candidate))->assertSessionHas('error');

        $hr->post(route('admin.hr.recruitment.toggle', $opening))->assertSessionHas('success');
        $hr->post(route('admin.hr.recruitment.candidates.store', $opening), ['name' => 'Terlambat'])->assertStatus(422);
        $hr->get(route('admin.hr.recruitment.index'))->assertOk();
        $hr->get(route('admin.hr.recruitment.candidates.index', $opening))->assertOk();
    }

    public function test_only_recruitment_managers_get_in(): void
    {
        $opening = JobOpening::create(['title' => 'Admin', 'headcount' => 1]);
        $staff = User::factory()->withRole(Access::KARYAWAN)->create(['is_active' => true]);

        $this->actingAs($staff)->get(route('admin.hr.recruitment.index'))->assertForbidden();
        $this->get(route('admin.hr.recruitment.candidates.index', $opening))->assertForbidden();
        $this->get(route('admin.hr.onboarding.index'))->assertForbidden();
    }
}
