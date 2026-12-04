<?php

namespace Database\Factories;

use App\Domain\Hr\Models\Employee;
use App\Domain\Hr\Models\WorkSchedule;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Employee> */
class EmployeeFactory extends Factory
{
    protected $model = Employee::class;

    public function definition(): array
    {
        return [
            'employee_no' => 'T-'.fake()->unique()->numerify('#####'),
            'full_name' => fake()->name(),
            'gender' => fake()->randomElement(['L', 'P']),
            'join_date' => now()->subYears(3)->toDateString(),
            'employment_status' => 'pkwtt',
            'status' => 'active',
            'work_schedule_id' => fn () => WorkSchedule::default()?->id,
            'attendance_mode' => 'office',
        ];
    }
}
