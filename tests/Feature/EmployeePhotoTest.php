<?php

namespace Tests\Feature;

use App\Domain\Hr\HrServiceProvider;
use App\Domain\Hr\Models\Employee;
use App\Models\User;
use App\Support\Access;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/** Foto karyawan: unggah, ganti, hapus, dan siapa yang boleh melihatnya. */
class EmployeePhotoTest extends TestCase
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
    }

    private function staff(string $role): Employee
    {
        $user = User::factory()->withRole($role)->create(['is_active' => true]);

        return Employee::factory()->create(['user_id' => $user->id, 'full_name' => $user->name]);
    }

    /** @return array<string, mixed> */
    private function payload(Employee $employee, array $extra = []): array
    {
        return ['full_name' => $employee->full_name, 'gender' => 'P', 'employment_status' => 'pkwtt', 'attendance_mode' => 'field', 'status' => 'active', 'employee_no' => '', ...$extra];
    }

    public function test_hr_uploads_replaces_and_removes_a_photo(): void
    {
        $hr = $this->staff(Access::SDM);
        $employee = $this->staff(Access::KARYAWAN);
        $this->actingAs($hr->user);

        $this->put(route('admin.hr.employees.update', $employee), $this->payload($employee, ['photo' => UploadedFile::fake()->image('a.jpg', 600, 400)]))->assertSessionHasNoErrors();
        $media = $employee->fresh()->getFirstMedia('photo');
        $this->assertNotNull($media);
        $this->assertTrue($media->hasGeneratedConversion('thumb'), 'versi kecil dibuat saat itu juga');

        $this->put(route('admin.hr.employees.update', $employee), $this->payload($employee, ['photo' => UploadedFile::fake()->image('b.png', 300, 300)]))->assertSessionHasNoErrors();
        $this->assertCount(1, $employee->fresh()->getMedia('photo'), 'foto baru menggantikan yang lama');

        $this->get($employee->fresh()->photoUrl())->assertOk();
        $this->get($employee->fresh()->photoUrl(full: true))->assertOk();

        $this->put(route('admin.hr.employees.update', $employee), $this->payload($employee, ['remove_photo' => '1']))->assertSessionHasNoErrors();
        $this->assertNull($employee->fresh()->getFirstMedia('photo'));
        $this->get(route('admin.hr.employees.photo', $employee))->assertNotFound();
    }

    public function test_only_images_up_to_4mb_are_accepted(): void
    {
        $hr = $this->staff(Access::SDM);
        $employee = $this->staff(Access::KARYAWAN);
        $this->actingAs($hr->user);

        $this->put(route('admin.hr.employees.update', $employee), $this->payload($employee, ['photo' => UploadedFile::fake()->create('x.pdf', 20, 'application/pdf')]))->assertSessionHasErrors('photo');
        $this->put(route('admin.hr.employees.update', $employee), $this->payload($employee, ['photo' => UploadedFile::fake()->image('big.jpg')->size(5000)]))->assertSessionHasErrors('photo');
        $this->assertNull($employee->fresh()->getFirstMedia('photo'));
    }

    public function test_the_photo_is_private_and_reaches_the_screens(): void
    {
        $hr = $this->staff(Access::SDM);
        $employee = $this->staff(Access::KARYAWAN);
        $other = $this->staff(Access::KARYAWAN);
        $file = UploadedFile::fake()->image('p.jpg');
        $employee->addMedia($file->getPathname())->usingFileName('foto.jpg')->preservingOriginal()->toMediaCollection('photo');

        $this->get(route('admin.hr.employees.photo', $employee))->assertRedirect(); // tamu: ke halaman masuk
        $this->actingAs($other->user)->get(route('admin.hr.employees.photo', $employee))->assertNotFound(); // di luar jangkauannya: tidak diakui ada

        $this->actingAs($hr->user)->get(route('admin.hr.employees.show', $employee))
            ->assertInertia(fn (Assert $page) => $page->where('employee.photo_url', fn ($url) => str_contains($url, '/photo')));
        $this->get(route('admin.hr.employees.index'))->assertInertia(fn (Assert $page) => $page->has('table.data.0.photo_url'));
        $this->get(route('admin.hr.employees.edit', $employee))->assertInertia(fn (Assert $page) => $page->whereNot('employee.photo_url', null));
    }
}
