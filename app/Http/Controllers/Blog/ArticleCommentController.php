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
 * A like that went through answers in Arabic and English, as the site shows both.
 */
class ArticleCommentController extends Controller
{
    use ApiResponse;

    /** What each comment carries beside its own fields. */
    private const RELATIONS = ['parent', 'user:id,name,image'];

    /**
     * An article's comments, 8 per page, each with its parent and author.
     *
     * Answers 404 with an empty body when the article has no comments. Commenters
     * show with their id, name and picture only.
     */
    public function index(ListArticleCommentsRequest $request): JsonResponse
    {
        $comments = ArticleComment::where('article_id', $request->validated('article_id'))
            ->with(self::RELATIONS)
            ->paginate(8);

        if ($comments->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($comments, 200);
    }

    /**
     * Comment on an article, or reply to a comment with `parent_id`.
     *
     * Only user accounts can comment. Answers with the comment as the list shows it.
     */
    public function store(StoreArticleComment $request): JsonResponse
    {
        $comment = ArticleComment::create($request->validated() + ['user_id' => $request->user()->id]);

        return $this->successResponse($comment->refresh()->load(self::RELATIONS), 201);
    }

    /**
     * Edit your own comment.
     */
    public function update(UpdateArticleCommentRequest $request, ArticleComment $comment): JsonResponse
    {
        $comment->update($request->validated());

        return $this->successResponse($comment->load(self::RELATIONS), 200);
    }

    /**
     * Like a comment on an article the caller can read.
     */
    public function like(Request $request, ArticleComment $comment): JsonResponse
    {
        if (! $this->callerIsUser($request)) {
            return $this->errorResponse('Only user accounts can like comments.', 403);
        }

        if ($comment->article->status !== 'published' && ! AccountAccess::isAdmin($request->user())) {
            return $this->errorResponse(__('blog.comment_not_found'), 404);
        }

        try {
            // The unique key on (user_id, comment_id) also stops a second like sent at the same moment.
            DB::transaction(function () use ($comment, $request) {
                $comment->likes()->attach($request->user()->id);
                // toBase() leaves updated_at alone: a like is not an edit.
                ArticleComment::whereKey($comment->id)->toBase()->increment('likes_count');
            });
        } catch (UniqueConstraintViolationException) {
            return $this->errorResponse(__('blog.already_liked'), 400);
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
                ArticleComment::whereKey($comment->id)->toBase()->decrement('likes_count');
            }

            return $detached > 0;
        });

        if (! $removed) {
            return $this->errorResponse(__('blog.not_liked'), 400);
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
