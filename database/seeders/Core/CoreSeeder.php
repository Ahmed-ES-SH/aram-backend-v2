<?php

namespace Database\Seeders\Core;

use Illuminate\Database\Seeder;

/**
 * Reference data and site content the app needs to run:
 * categories, currencies, legal pages, footer, page sections and service pages.
 */
class CoreSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            AboutSectionSeeder::class,
            AboutSeeder::class,
            SlideSeeder::class,
            CategorySeeder::class,
            ServiceCategorySeeder::class,
            CardCategorySeeder::class,
            ArticleCategorySeeder::class,
            TagSeeder::class,
            SubCategorySeeder::class,
            FooterListSeeder::class,
            KeyWordSeeder::class,
            CurrencySeeder::class,
            PrivacyPolicySeeder::class,
            TermsConditionSeeder::class,
            SocialContactInfoSeeder::class,
            ServicePageSeeder::class,
            VariableDataSeeder::class,
        ]);
    }
}
