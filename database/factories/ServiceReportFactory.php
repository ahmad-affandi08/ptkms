<?php

namespace Database\Factories;

use App\Models\ServiceReport;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ServiceReport>
 */
class ServiceReportFactory extends Factory
{
    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'customer_name' => 'RS '.fake()->city(),
            'customer_address' => fake()->address(),
            'customer_phone' => '+62812'.fake()->numerify('#######'),
            'device_name' => 'Patient Monitor',
            'serial_number' => fake()->bothify('SN-####??'),
            'device_location' => 'ICU',
            'complaint' => 'Layar mati sendiri.',
        ];
    }
}
