<?php

namespace Database\Seeders\Demo;

use Illuminate\Database\Seeder;

/**
 * Fake users, organizations and activity for local development and demos.
 * Run after CoreSeeder. Never run in production: UsersSeeder creates admin
 * accounts with a known password.
 */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            UsersSeeder::class,
            ArticleSeeder::class,
            ArticleInteractionSeeder::class,
            PromoterSeeder::class,
            CardsTableSeeder::class,
            PromotionActivitySeeder::class,
            CouponSeeder::class,
            MemberSeeder::class,
            OrganizationSeeder::class,
            AppointmentSeeder::class,
            OfferSeeder::class,
            OrganizatioPrivacyPolicySeeder::class,
            OrganizatioTermsConditionSeeder::class,
            OrganizationReviewSeeder::class,
            FamilyMemberSeeder::class,
            QuestionAnswerSeeder::class,
            CommentSeeder::class,
            ContactMessagesSeeder::class,
            TransactionSeeder::class,
            ReferralSeeder::class,
            ServiceTrackingDemoSeeder::class,
        ]);
    }
}
