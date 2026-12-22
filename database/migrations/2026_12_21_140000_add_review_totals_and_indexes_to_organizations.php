<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * organizations.rating was set by hand and never followed the reviews, while public
     * lists sort and filter by it. It now holds the reviews' average, kept up to date with
     * reviews_count when a review changes.
     */
    public function up(): void
    {
        Schema::table('organizations', function (Blueprint $table) {
            $table->unsignedInteger('reviews_count')->default(0)->after('rating');
            // Public lists: published organizations, newest first.
            $table->index(['status', 'created_at']);
        });

        DB::table('organizations')->update([
            'rating' => DB::raw('(SELECT COALESCE(ROUND(AVG(stars), 2), 0) FROM organization_reviews WHERE organization_reviews.organization_id = organizations.id)'),
            'reviews_count' => DB::raw('(SELECT COUNT(*) FROM organization_reviews WHERE organization_reviews.organization_id = organizations.id)'),
        ]);

        Schema::table('appointments', function (Blueprint $table) {
            // Booked times and the booking overlap check read one organization's day.
            $table->index(['organization_id', 'start_time']);
        });

        $this->keepOneLikePerUserAndReview();

        Schema::table('review_likes_checks', function (Blueprint $table) {
            $table->unique(['user_id', 'review_id']);
        });
    }

    public function down(): void
    {
        $needsUserIndex = ! Schema::hasIndex('review_likes_checks', ['user_id']);

        Schema::table('review_likes_checks', function (Blueprint $table) use ($needsUserIndex) {
            // The foreign key on user_id needs an index once the unique key is gone.
            if ($needsUserIndex) {
                $table->index('user_id');
            }
            $table->dropUnique(['user_id', 'review_id']);
        });

        $needsOrganizationIndex = ! Schema::hasIndex('appointments', ['organization_id']);

        Schema::table('appointments', function (Blueprint $table) use ($needsOrganizationIndex) {
            if ($needsOrganizationIndex) {
                $table->index('organization_id');
            }
            $table->dropIndex(['organization_id', 'start_time']);
        });

        Schema::table('organizations', function (Blueprint $table) {
            $table->dropIndex(['status', 'created_at']);
            $table->dropColumn('reviews_count');
        });
    }

    /**
     * Two quick clicks could store a like twice. The extra rows are removed and each
     * review's like_counts recounted from the rows that remain.
     */
    private function keepOneLikePerUserAndReview(): void
    {
        DB::table('review_likes_checks as later')
            ->join('review_likes_checks as first', function ($join) {
                $join->on('first.user_id', '=', 'later.user_id')
                    ->on('first.review_id', '=', 'later.review_id')
                    ->on('first.id', '<', 'later.id');
            })
            ->delete();

        DB::table('organization_reviews')->update([
            'like_counts' => DB::raw('(SELECT COUNT(*) FROM review_likes_checks WHERE review_likes_checks.review_id = organization_reviews.id)'),
        ]);
    }
};
