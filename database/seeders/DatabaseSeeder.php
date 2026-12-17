<?php

namespace Database\Seeders;

use Database\Seeders\Core\CoreSeeder;
use Database\Seeders\Demo\DemoSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Core data always; demo data everywhere except production.
     */
    public function run(): void
    {
        $this->call(CoreSeeder::class);

        if (app()->isProduction()) {
            $this->command?->warn('Skipping demo data in production.');

            return;
        }

        $this->call(DemoSeeder::class);
    }
}
