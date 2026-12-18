<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\ArticleReactionRequest;
use App\Http\Requests\Blog\SetArticleReactionRequest;
use App\Services\Blog\ArticleReactionService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

/**
 * A signed-in user's reaction to an article: love, like, dislike or laughter.
 * Organization accounts can't react.
 */
class ArticleInteractionsController extends Controller
{
    use ApiResponse;

    public function __construct(private readonly ArticleReactionService $reactions) {}

    /**
     * The caller's reaction to an article.
     *
     * `interaction_type` is null when they haven't reacted.
     */
    public function show(ArticleReactionRequest $request): JsonResponse
    {
        $type = $this->reactions->current($request->user()->id, (int) $request->validated('article_id'));

        return $this->successResponse(['interaction_type' => $type], 200);
    }

    /**
     * Set the caller's reaction, replacing any earlier one.
     *
     * Answers 201 when this is their first reaction to the article, 200 when it
     * replaced another one, and 400 when they already have this reaction. The data
     * is the article's reaction counts.
     */
    public function update(SetArticleReactionRequest $request): JsonResponse
    {
        $result = $this->reactions->react(
            $request->user()->id,
            (int) $request->validated('article_id'),
            $request->validated('interaction_type'),
        );

        if ($result === null) {
            return $this->errorResponse('User already reacted with the same type.', 400);
        }

        return $this->successResponse($result['counts'], $result['created'] ? 201 : 200);
    }

    /**
     * Take back the caller's reaction.
     */
    public function destroy(ArticleReactionRequest $request): JsonResponse
    {
        if (! $this->reactions->remove($request->user()->id, (int) $request->validated('article_id'))) {
            return $this->errorResponse('User has not reacted to this article.', 404);
        }

        return $this->successResponse('Interaction removed successfully.', 200);
    }
}
