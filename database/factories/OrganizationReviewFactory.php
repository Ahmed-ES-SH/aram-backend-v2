<?php

namespace Database\Factories;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<\App\Models\OrganizationReview>
 */
class OrganizationReviewFactory extends Factory
{
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'organization_id' => Organization::factory(),
            'stars' => 5,
            'head_line' => fake()->sentence(3),
            'content' => fake()->paragraph(),
        ];
    }
}
