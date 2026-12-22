<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One user could post any number of reviews for one organization and push its rating up
     * or down alone. Each user now keeps one review per organization: the newest is kept,
     * older ones are removed, and the ratings are recounted from what remains.
     */
    public function up(): void
    {
        $this->keepNewestReviewPerUserAndOrganization();

        Schema::table('organization_reviews', function (Blueprint $table) {
            $table->unique(['user_id', 'organization_id']);
        });
    }

    public function down(): void
    {
        $needsUserIndex = ! Schema::hasIndex('organization_reviews', ['user_id']);

        Schema::table('organization_reviews', function (Blueprint $table) use ($needsUserIndex) {
            // The foreign key on user_id needs an index once the unique key is gone.
            if ($needsUserIndex) {
                $table->index('user_id');
            }
            $table->dropUnique(['user_id', 'organization_id']);
        });
    }

    private function keepNewestReviewPerUserAndOrganization(): void
    {
        $affected = DB::table('organization_reviews')
            ->select('organization_id')
            ->groupBy('user_id', 'organization_id')
            ->havingRaw('COUNT(*) > 1')
            ->pluck('organization_id')
            ->unique();

        if ($affected->isEmpty()) {
            return;
        }

        DB::table('organization_reviews as older')
            ->join('organization_reviews as newer', function ($join) {
                $join->on('newer.user_id', '=', 'older.user_id')
                    ->on('newer.organization_id', '=', 'older.organization_id')
                    ->on('newer.id', '>', 'older.id');
            })
            ->delete();

        DB::table('organizations')->whereIn('id', $affected)->update([
            'rating' => DB::raw('(SELECT COALESCE(ROUND(AVG(stars), 2), 0) FROM organization_reviews WHERE organization_reviews.organization_id = organizations.id)'),
            'reviews_count' => DB::raw('(SELECT COUNT(*) FROM organization_reviews WHERE organization_reviews.organization_id = organizations.id)'),
        ]);
    }
};
