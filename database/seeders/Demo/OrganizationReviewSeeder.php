<?php

namespace Database\Seeders\Demo;

use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\User;
use Faker\Factory as Faker; // لو عندك موديل المنظمات
use Illuminate\Database\Seeder;

class OrganizationReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $faker = Faker::create();

        $userIds = User::pluck('id')->toArray();
        $organizationIds = Organization::pluck('id')->toArray();

        if (empty($userIds) || empty($organizationIds)) {
            return; // تجنب حدوث خطأ لو مفيش بيانات
        }

        $reviews = [];

        foreach ($organizationIds as $orgId) {
            // One review per user and organization (unique index).
            foreach ($faker->randomElements($userIds, min(10, count($userIds))) as $userId) {
                $reviews[] = [
                    'stars' => $faker->numberBetween(1, 5),
                    'head_line' => $faker->sentence(6),
                    'content' => $faker->paragraph(3),
                    'like_counts' => $faker->optional()->numberBetween(0, 100) ?? 0,
                    'user_id' => $userId,
                    'organization_id' => $orgId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
            }
        }

        OrganizationReview::insert($reviews);
    }
}
