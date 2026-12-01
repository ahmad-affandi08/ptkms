<?php

namespace Database\Factories;

use App\Models\User;
use App\Support\Access;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'email' => fake()->unique()->safeEmail(),
            'email_verified_at' => now(),
            'password' => static::$password ??= Hash::make('password'),
            'remember_token' => Str::random(10),
        ];
    }

    /** Beri peran bawaan (dibuat bila belum ada) dan/atau izin langsung; untuk tes dan seeder. */
    public function withRole(string $role = '', string ...$permissions): static
    {
        return $this->afterCreating(function (User $user) use ($role, $permissions) {
            Role::where('name', $role)->exists() || Access::sync();
            $role && $user->assignRole($role);
            $permissions && $user->givePermissionTo($permissions);
        });
    }

    /**
     * Indicate that the model's email address should be unverified.
     */
    public function unverified(): static
    {
        return $this->state(fn (array $attributes) => [
            'email_verified_at' => null,
        ]);
    }
}
