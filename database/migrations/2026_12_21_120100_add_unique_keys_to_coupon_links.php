<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CouponService::send upserts these links on (account, coupon). MySQL's upsert updates
     * only on a unique key, so without one every send added a duplicate row.
     */
    private const LINKS = [
        'coupon_users' => 'user_id',
        'coupon_organizations' => 'organization_id',
        'coupon_categories' => 'subcategory_id',
    ];

    public function up(): void
    {
        foreach (self::LINKS as $table => $column) {
            $this->keepNewestDuplicate($table, $column);

            Schema::table($table, function (Blueprint $blueprint) use ($column) {
                $blueprint->unique(['coupon_id', $column]);
            });
        }
    }

    public function down(): void
    {
        foreach (self::LINKS as $table => $column) {
            $needsIndex = ! Schema::hasIndex($table, ['coupon_id']);

            Schema::table($table, function (Blueprint $blueprint) use ($column, $needsIndex) {
                // The foreign key on coupon_id needs an index once the unique key is gone.
                if ($needsIndex) {
                    $blueprint->index('coupon_id');
                }
                $blueprint->dropUnique(['coupon_id', $column]);
            });
        }
    }

    /**
     * Keeps the newest row of each duplicate link: it holds the limit and usage of the
     * latest send, which is what the upsert would have left.
     */
    private function keepNewestDuplicate(string $table, string $column): void
    {
        DB::table("{$table} as older")
            ->join("{$table} as newer", function ($join) use ($column) {
                $join->on('newer.coupon_id', '=', 'older.coupon_id')
                    ->on("newer.{$column}", '=', "older.{$column}")
                    ->on('newer.id', '>', 'older.id');
            })
            ->delete();
    }
};
