<?php

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;

/**
 * @extends Factory<\App\Models\Organization>
 */
class OrganizationFactory extends Factory
{
    protected static ?string $password;

    public function definition(): array
    {
        return [
            'title' => fake()->unique()->company(), // organizations.title is unique
            'description' => fake()->sentence(),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'order' => fake()->unique()->numberBetween(1, 1_000_000),
            'open_at' => '09:00',
            'close_at' => '17:00',
            'booking_status' => true,
            'status' => 'published',
        ];
    }
}
