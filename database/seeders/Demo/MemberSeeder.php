<?php

namespace Database\Seeders\Demo;

use App\Models\Member;
use Faker\Factory as Faker;
use Illuminate\Database\Seeder;

class MemberSeeder extends Seeder
{
    /**
     * تشغيل Seeder لملء قاعدة البيانات بأعضاء تجريبيين.
     */
    public function run(): void
    {
        $faker = Faker::create();

        // إنشاء 50 بريدًا إلكترونيًا تجريبيًا
        for ($i = 0; $i < 50; $i++) {
            Member::create([
                'email' => $faker->unique()->safeEmail, // بريد إلكتروني عشوائي وفريد
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}
