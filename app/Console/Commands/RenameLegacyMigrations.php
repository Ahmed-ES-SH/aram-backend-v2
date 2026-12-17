<?php

declare(strict_types=1);

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Run once on any database migrated before the Phase 2 file renames, before
 * `php artisan migrate`. Without it, Laravel sees the renamed files as new
 * and tries to create tables that already exist.
 */
final class RenameLegacyMigrations extends Command
{
    protected $signature = 'migrations:rename-legacy {--dry-run : List the changes without writing them}';

    protected $description = 'Point the migrations table at the renamed Phase 2 migration files';

    private const RENAMES = [
        '2025_5_25_161824_create_promoters_table' => '2025_05_25_161824_create_promoters_table',
        '2025_5_26_120222_create_promotion_activities_table' => '2025_05_26_120222_create_promotion_activities_table',
        '2025_5_26_134719_create_service_categories_table' => '2025_05_26_134719_create_service_categories_table',
        '2025_8_26_020814_create_promoter_ratios_table' => '2025_08_26_020814_create_promoter_ratios_table',
        '2025_9_20_105424_create_service_orders_table' => '2025_12_11_000012_create_service_orders_table',
        '2026_10_27_444440407_create_referrals_table' => '2026_10_27_000000_create_referrals_table',
    ];

    public function handle(): int
    {
        $table = config('database.migrations.table');
        $isDryRun = (bool) $this->option('dry-run');

        DB::transaction(function () use ($table, $isDryRun): void {
            foreach (self::RENAMES as $oldName => $newName) {
                $this->renameMigration($table, $oldName, $newName, $isDryRun);
            }
        });

        return self::SUCCESS;
    }

    private function renameMigration(string $table, string $oldName, string $newName, bool $isDryRun): void
    {
        if (! DB::table($table)->where('migration', $oldName)->exists()) {
            $this->line("Skipped {$oldName}: not in the {$table} table.");

            return;
        }

        if ($isDryRun) {
            $this->line("Would rename {$oldName} to {$newName}.");

            return;
        }

        DB::table($table)->where('migration', $oldName)->update(['migration' => $newName]);
        $this->info("Renamed {$oldName} to {$newName}.");
    }
}
