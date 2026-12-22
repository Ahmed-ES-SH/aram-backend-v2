<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A promoter is an account, so it is keyed by (promoter_type, promoter_id). With the old
     * key on promoter_id alone, a user and an organization with the same id could not both
     * be promoters, and an activity's promoter_type was never checked.
     */
    public function up(): void
    {
        $this->repairActivitiesByReferralCode();
        $this->failOnActivitiesWithoutPromoter();

        $oldForeignKey = $this->promoterForeignKeyName();

        Schema::table('promotion_activities', function (Blueprint $table) use ($oldForeignKey) {
            $table->dropForeign($oldForeignKey);
        });

        Schema::table('promoters', function (Blueprint $table) {
            $table->dropUnique(['promoter_id']);
            $table->unique(['promoter_type', 'promoter_id']);
        });

        Schema::table('promotion_activities', function (Blueprint $table) {
            $table->foreign(['promoter_type', 'promoter_id'])
                ->references(['promoter_type', 'promoter_id'])->on('promoters')
                ->cascadeOnDelete();
            // Email verification finds a referred member's signup activity by member.
            $table->index(['member_type', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::table('promotion_activities', function (Blueprint $table) {
            $table->dropIndex(['member_type', 'member_id']);
            $table->dropForeign(['promoter_type', 'promoter_id']);
        });

        Schema::table('promoters', function (Blueprint $table) {
            $table->dropUnique(['promoter_type', 'promoter_id']);
            $table->unique('promoter_id');
        });

        Schema::table('promotion_activities', function (Blueprint $table) {
            $table->foreign('promoter_id')->references('promoter_id')->on('promoters')->cascadeOnDelete();
        });
    }

    /**
     * The create migration chained ->index() onto the foreign key, which MySQL took as the
     * key's name ("1"), so the name is read from the schema instead of guessed.
     */
    private function promoterForeignKeyName(): string
    {
        return DB::selectOne(
            'SELECT CONSTRAINT_NAME AS name FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME = ?',
            ['promotion_activities', 'promoter_id', 'promoters'],
        )->name;
    }

    /**
     * Referral sign-ups stored promoters.id instead of the promoter's account id. Each such
     * row kept the referral code, which names its promoter, so the right ids are restored.
     */
    private function repairActivitiesByReferralCode(): void
    {
        DB::table('promotion_activities as activity')
            ->join('promoters as by_code', 'by_code.referral_code', '=', 'activity.ref_code')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('promoters as owner')
                ->whereColumn('owner.promoter_type', 'activity.promoter_type')
                ->whereColumn('owner.promoter_id', 'activity.promoter_id'))
            ->update([
                'activity.promoter_type' => DB::raw('by_code.promoter_type'),
                'activity.promoter_id' => DB::raw('by_code.promoter_id'),
            ]);
    }

    private function failOnActivitiesWithoutPromoter(): void
    {
        $orphans = DB::table('promotion_activities as activity')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))->from('promoters as owner')
                ->whereColumn('owner.promoter_type', 'activity.promoter_type')
                ->whereColumn('owner.promoter_id', 'activity.promoter_id'))
            ->count();

        if ($orphans > 0) {
            throw new RuntimeException("{$orphans} promotion_activities rows match no promoter by (promoter_type, promoter_id); fix or remove them, then migrate again.");
        }
    }
};
