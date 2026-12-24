<?php

namespace App\Services\Blog;

use App\Models\ArticleInteractions;
use App\Models\UserArticleInteraction;
use Illuminate\Support\Facades\DB;

/**
 * One reaction per user and article, with running counts on the article's
 * interactions row. Every change runs in a transaction that locks the counts row
 * and the user's reaction, so two requests at once don't lose an update. The
 * counts row is made with an article's first reaction; until then there is
 * nothing to lock.
 */
class ArticleReactionService
{
    /** Reaction type => the count column it adds to. */
    private const COLUMNS = [
        'love' => 'loves',
        'like' => 'likes',
        'dislike' => 'dislikes',
        'laughter' => 'laughters',
    ];

    /**
     * @return list<string>
     */
    public static function types(): array
    {
        return array_keys(self::COLUMNS);
    }

    /**
     * The user's reaction to the article, or null if they haven't reacted.
     */
    public function current(int $userId, int $articleId): ?string
    {
        return UserArticleInteraction::where('user_id', $userId)
            ->where('article_id', $articleId)
            ->value('interaction_type');
    }

    /**
     * Set the user's reaction, adding it or swapping the old one.
     *
     * @return array{counts: ArticleInteractions, created: bool}|null null when the
     *                                                                user already has this reaction
     */
    public function react(int $userId, int $articleId, string $type): ?array
    {
        return DB::transaction(function () use ($userId, $articleId, $type) {
            $counts = ArticleInteractions::query()->lockForUpdate()->firstOrCreate(['article_id' => $articleId]);
            $reaction = $this->reactionRow($userId, $articleId);

            if ($reaction?->interaction_type === $type) {
                return null;
            }

            if ($reaction) {
                $counts->decrement(self::COLUMNS[$reaction->interaction_type]);
                $reaction->update(['interaction_type' => $type]);
            } else {
                UserArticleInteraction::create(['user_id' => $userId, 'article_id' => $articleId, 'interaction_type' => $type]);
                $counts->increment('total_reactions');
            }
            $counts->increment(self::COLUMNS[$type]);

            // The first reaction makes the row, and the other counters get their 0 from the database.
            return ['counts' => $counts->refresh(), 'created' => $reaction === null];
        });
    }

    /**
     * Take the user's reaction back.
     *
     * @return bool false when the user hadn't reacted
     */
    public function remove(int $userId, int $articleId): bool
    {
        return DB::transaction(function () use ($userId, $articleId) {
            $counts = ArticleInteractions::query()->lockForUpdate()->firstWhere('article_id', $articleId);
            $reaction = $this->reactionRow($userId, $articleId);

            if (! $reaction) {
                return false;
            }

            // Counts rows are made with the first reaction, so this only guards hand-edited data.
            $counts?->decrement(self::COLUMNS[$reaction->interaction_type]);
            $counts?->decrement('total_reactions');
            $reaction->delete();

            return true;
        });
    }

    private function reactionRow(int $userId, int $articleId): ?UserArticleInteraction
    {
        return UserArticleInteraction::where('user_id', $userId)
            ->where('article_id', $articleId)
            ->lockForUpdate()
            ->first();
    }
}
