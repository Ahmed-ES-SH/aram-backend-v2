<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\ListArticleCommentsRequest;
use App\Http\Requests\Blog\StoreArticleComment;
use App\Http\Requests\Blog\UpdateArticleCommentRequest;
use App\Models\ArticleComment;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Comments on articles and likes on comments. All of it needs a signed-in account.
 * Like messages come in Arabic and English, as the site shows both.
 */
class ArticleCommentController extends Controller
{
    use ApiResponse;

    /**
     * An article's comments, 8 per page, each with its parent and author.
     *
     * Answers 404 with an empty body when the article has no comments. Commenters
     * show with their id, name and picture only.
     */
    public function index(ListArticleCommentsRequest $request): JsonResponse
    {
        $comments = ArticleComment::where('article_id', $request->validated('article_id'))
            ->with(['parent', 'user:id,name,image'])
            ->paginate(8);

        if ($comments->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($comments, 200);
    }

    /**
     * Comment on an article, or reply to a comment with `parent_id`.
     *
     * Only user accounts can comment.
     */
    public function store(StoreArticleComment $request): JsonResponse
    {
        $comment = ArticleComment::create($request->validated() + ['user_id' => $request->user()->id]);

        return $this->successResponse($comment, 201);
    }

    /**
     * Edit your own comment.
     */
    public function update(UpdateArticleCommentRequest $request, ArticleComment $comment): JsonResponse
    {
        $comment->update($request->validated());

        return $this->successResponse($comment, 200);
    }

    /**
     * Like a comment.
     */
    public function like(Request $request, ArticleComment $comment): JsonResponse
    {
        if (! $this->callerIsUser($request)) {
            return $this->errorResponse('Only user accounts can like comments.', 403);
        }

        try {
            // The unique key on (user_id, comment_id) also stops a second like sent at the same moment.
            DB::transaction(function () use ($comment, $request) {
                $comment->likes()->attach($request->user()->id);
                $comment->increment('likes_count');
            });
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse([
                'ar' => 'لقد سجلت إعجابك بهذا التعليق من قبل.',
                'en' => 'You have already liked this comment.',
            ], 400);
        }

        return $this->successResponse([
            'ar' => 'تم تسجيل إعجابك بالتعليق.',
            'en' => 'You have liked the comment.',
        ], 200);
    }

    /**
     * Take back your like on a comment.
     */
    public function unlike(Request $request, ArticleComment $comment): JsonResponse
    {
        if (! $this->callerIsUser($request)) {
            return $this->errorResponse('Only user accounts can like comments.', 403);
        }

        $removed = DB::transaction(function () use ($comment, $request) {
            $detached = $comment->likes()->detach($request->user()->id);
            if ($detached) {
                $comment->decrement('likes_count');
            }

            return $detached > 0;
        });

        if (! $removed) {
            return $this->errorResponse([
                'ar' => 'لم تسجل إعجابك بهذا التعليق من قبل.',
                'en' => 'You have not liked this comment before.',
            ], 400);
        }

        return $this->successResponse([
            'ar' => 'تم إلغاء إعجابك بالتعليق.',
            'en' => 'You have unliked the comment.',
        ], 200);
    }

    /**
     * An organization's id would be saved as a user id, so only user accounts can like.
     */
    private function callerIsUser(Request $request): bool
    {
        return AccountAccess::type($request->user()) === 'user';
    }
}
