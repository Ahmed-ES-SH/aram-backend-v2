<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Reaction type => its counter column, as in ArticleReactionService. */
    private const COUNTERS = ['love' => 'loves', 'like' => 'likes', 'dislike' => 'dislikes', 'laughter' => 'laughters'];

    /**
     * A quick double click could store a reaction or a comment like twice. The extra
     * rows are removed, every counter is recounted from the rows that remain, and unique
     * keys stop it happening again. totalReactions, the one camelCase column, is renamed.
     */
    public function up(): void
    {
        $this->keepNewest('user_article_interactions', ['user_id', 'article_id']);
        $this->keepNewest('comment_likes', ['user_id', 'comment_id']);
        $this->keepOldest('article_interactions', ['article_id']);

        Schema::table('article_interactions', function (Blueprint $table) {
            $table->renameColumn('totalReactions', 'total_reactions');
        });

        $this->recount();

        Schema::table('user_article_interactions', function (Blueprint $table) {
            $table->unique(['user_id', 'article_id']);
        });
        Schema::table('comment_likes', function (Blueprint $table) {
            $table->unique(['user_id', 'comment_id']);
        });
        Schema::table('article_interactions', function (Blueprint $table) {
            $table->unique('article_id');
        });
        Schema::table('articles', function (Blueprint $table) {
            // The public lists: newest first, and most viewed.
            $table->index(['status', 'created_at']);
            $table->index(['status', 'views']);
        });
    }

    public function down(): void
    {
        Schema::table('articles', function (Blueprint $table) {
            $table->dropIndex(['status', 'views']);
            $table->dropIndex(['status', 'created_at']);
        });

        // Each foreign key needs an index of its own once the unique key that served it is gone.
        foreach ([
            'user_article_interactions' => [['user_id', 'article_id'], 'user_id'],
            'comment_likes' => [['user_id', 'comment_id'], 'user_id'],
            'article_interactions' => [['article_id'], 'article_id'],
        ] as $tableName => [$unique, $foreignKeyColumn]) {
            $needsIndex = ! collect(Schema::getIndexes($tableName))
                ->contains(fn (array $index) => ! $index['unique'] && $index['columns'] === [$foreignKeyColumn]);

            Schema::table($tableName, function (Blueprint $table) use ($unique, $foreignKeyColumn, $needsIndex) {
                if ($needsIndex) {
                    $table->index($foreignKeyColumn);
                }
                $table->dropUnique($unique);
            });
        }

        Schema::table('article_interactions', function (Blueprint $table) {
            $table->renameColumn('total_reactions', 'totalReactions');
        });
    }

    private function keepNewest(string $table, array $columns): void
    {
        $this->deleteDuplicates($table, $columns, '<');
    }

    private function keepOldest(string $table, array $columns): void
    {
        $this->deleteDuplicates($table, $columns, '>');
    }

    /**
     * Deletes each row that has a twin on the given columns whose id compares as given.
     */
    private function deleteDuplicates(string $table, array $columns, string $removeWhenIdIs): void
    {
        DB::table("{$table} as doomed")
            ->join("{$table} as kept", function ($join) use ($columns, $removeWhenIdIs) {
                foreach ($columns as $column) {
                    $join->on("kept.{$column}", '=', "doomed.{$column}");
                }
                $join->on('doomed.id', $removeWhenIdIs, 'kept.id');
            })
            ->delete();
    }

    private function recount(): void
    {
        $reactions = fn (?string $type = null) => DB::raw(
            '(SELECT COUNT(*) FROM user_article_interactions u WHERE u.article_id = article_interactions.article_id'
            .($type ? " AND u.interaction_type = '{$type}'" : '').')'
        );

        $counters = ['total_reactions' => $reactions()];
        foreach (self::COUNTERS as $type => $column) {
            $counters[$column] = $reactions($type);
        }
        DB::table('article_interactions')->update($counters);

        DB::table('article_comments')->update([
            'likes_count' => DB::raw('(SELECT COUNT(*) FROM comment_likes WHERE comment_likes.comment_id = article_comments.id)'),
        ]);
    }
};
