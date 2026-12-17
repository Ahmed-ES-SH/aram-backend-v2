<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\Appointment>
 */
class AppointmentFactory extends Factory
{
    public function definition(): array
    {
        $start = now()->addDay()->setTime(10, 0);

        return [
            'user_id' => User::factory(),
            'organization_id' => Organization::factory(),
            'start_time' => $start,
            'end_time' => $start->copy()->addMinutes(30),
            'status' => 'pending',
            'is_paid' => 0,
        ];
    }
}
