<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\ListArticlesByStatusRequest;
use App\Http\Requests\Blog\ListArticlesByTagRequest;
use App\Http\Requests\Blog\ListArticlesRequest;
use App\Http\Requests\Blog\SearchArticlesRequest;
use App\Http\Requests\Blog\StoreArticleRequest;
use App\Http\Requests\Blog\UpdateArticleRequest;
use App\Models\Article;
use App\Services\Blog\ArticleViewCounter;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Cache\VersionedCache;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * Articles: the public blog lists and the admin screens. The list endpoints answer
 * 404 with an empty body when there is nothing to show, as they did before this
 * cleanup, so existing clients keep working.
 */
class ArticleController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/articles';

    /** What the paged lists load with each article. */
    private const LIST_RELATIONS = ['author:id,name,image', 'category', 'tags:id,tag'];

    /** Writes to articles, categories and tags drop the cache; views and author edits show within this time. */
    private const PUBLIC_CACHE_SECONDS = 300;

    public function __construct(
        private readonly ImageService $images,
        private readonly ArticleViewCounter $viewCounter,
    ) {}

    /**
     * List every article for the admin screens, 20 per page, newest first.
     *
     * Filter by category, author, status, a date range on the creation date, or
     * `search`, which matches the titles and bodies.
     */
    public function index(ListArticlesRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $articles = Article::query()
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['author_id'] ?? null, fn ($q, $id) => $q->where('author_id', $id))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['from_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '>=', $date))
            ->when($filters['to_date'] ?? null, fn ($q, $date) => $q->whereDate('created_at', '<=', $date))
            ->when($filters['search'] ?? null, fn ($q, $term) => $q->search($term))
            ->latest()
            ->with(['author:id,name,image', 'category', 'interactions:id,article_id,total_reactions'])
            ->withCount('comments', 'tags')
            ->paginate(20);

        return $this->pageOrNoContent($articles);
    }

    /**
     * Search every article, whatever its status, most viewed first.
     */
    public function adminSearch(SearchArticlesRequest $request): JsonResponse
    {
        $articles = Article::search($request->validated('search_content'))
            ->orderByDesc('views')
            ->withCount('comments', 'tags')
            ->with(['author:id,name,image', 'category:id,title_en,title_ar', 'interactions:id,article_id,total_reactions'])
            ->paginate(20);

        return $this->pageOrNoContent($articles);
    }

    /**
     * Search published articles, most viewed first.
     *
     * @unauthenticated
     */
    public function search(SearchArticlesRequest $request): JsonResponse
    {
        $articles = Article::published()
            ->search($request->validated('search_content'))
            ->orderByDesc('views')
            ->with(['author:id,name,image', 'category:id,title_en,title_ar', 'interactions:id,article_id,total_reactions'])
            ->withCount('comments')
            ->paginate(20);

        return $this->pageOrNoContent($articles);
    }

    /**
     * The 10 most viewed published articles.
     *
     * @unauthenticated
     */
    public function top(): JsonResponse
    {
        $articles = VersionedCache::remember(Article::BLOG_CACHE, 'top', self::PUBLIC_CACHE_SECONDS, fn () => Article::published()
            ->orderByDesc('views')
            ->with(['author:id,name,image', 'category:id,title_en,title_ar,image', 'tags:id,tag'])
            ->limit(10)
            ->get());

        return $this->listOrNoContent($articles);
    }

    /**
     * The 3 newest published articles.
     *
     * @unauthenticated
     */
    public function latest(): JsonResponse
    {
        $articles = VersionedCache::remember(Article::BLOG_CACHE, 'latest', self::PUBLIC_CACHE_SECONDS, fn () => Article::published()
            ->with(self::LIST_RELATIONS)
            ->withCount('tags')
            ->latest()
            ->limit(3)
            ->get());

        return $this->listOrNoContent($articles);
    }

    /**
     * Up to 8 published articles, picked at random.
     *
     * The pick stays the same for 5 minutes. An empty list answers 200 with no articles.
     *
     * @unauthenticated
     */
    public function random(): JsonResponse
    {
        $articles = VersionedCache::remember(Article::BLOG_CACHE, 'random', self::PUBLIC_CACHE_SECONDS, fn () => Article::published()
            ->with(['category', 'tags', 'author:id,name,image'])
            ->withCount('tags')
            ->inRandomOrder()
            ->limit(8)
            ->get());

        return $this->successResponse($articles, 200);
    }

    /**
     * Articles with one status, 12 per page, newest first.
     *
     * Only admins can list drafts and archived articles; others get 404.
     * `query` matches the titles and bodies, ignoring Arabic letter variants;
     * `category` keeps one category.
     *
     * @unauthenticated
     */
    public function byStatus(ListArticlesByStatusRequest $request, string $status): JsonResponse
    {
        if (! $this->canSee($request, $status)) {
            return $this->noContentResponse();
        }

        $filters = $request->validated();

        $articles = Article::where('status', $status)
            ->when($filters['query'] ?? null, fn ($q, $term) => $q->search($term))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->with(self::LIST_RELATIONS)
            ->withCount('tags')
            ->latest()
            ->paginate(12);

        return $this->pageOrNoContent($articles);
    }

    /**
     * Published articles with one tag, 12 per page.
     *
     * The response keeps its own shape, `data.articles` and `data.pagination`, as the
     * site already reads it.
     *
     * @unauthenticated
     */
    public function byTag(ListArticlesByTagRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $articles = Article::published()
            ->whereHas('tags', fn ($q) => $q->whereKey($filters['tag_id']))
            ->when($filters['category'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->with(['category', 'tags', 'author:id,name,image'])
            ->withCount('tags')
            ->paginate(12);

        if ($articles->total() === 0) {
            return $this->noContentResponse();
        }

        return response()->json([
            'data' => [
                'articles' => $articles->items(),
                'pagination' => [
                    'current_page' => $articles->currentPage(),
                    'last_page' => $articles->lastPage(),
                    'total' => $articles->total(),
                ],
            ],
            'message' => 'Articles retrieved successfully',
        ], 200);
    }

    /**
     * Show one article with its category, tags, author and reaction counts.
     *
     * Drafts and archived articles answer 404 to everyone but admins.
     *
     * @unauthenticated
     */
    public function show(Request $request, Article $article): JsonResponse
    {
        if (! $this->canSee($request, $article->status)) {
            return $this->errorResponse('Article not found.', 404);
        }

        if ($article->status === 'published') {
            $this->viewCounter->record($article, $request);
        }

        return $this->successResponse($article->load(['category', 'tags', 'author:id,name,image', 'interactions']), 200);
    }

    /**
     * Create an article.
     *
     * Send as multipart form data; the image is required.
     */
    public function store(StoreArticleRequest $request): JsonResponse
    {
        $article = Article::create($request->safe()->except('image'));
        $this->images->ImageUploaderwithvariable($request, $article, self::IMAGE_FOLDER, 'image');

        return $this->successResponse($article->refresh(), 201);
    }

    /**
     * Update an article.
     *
     * Send as multipart form data: POST with `_method=PUT`.
     */
    public function update(UpdateArticleRequest $request, Article $article): JsonResponse
    {
        $article->update($request->safe()->except('image'));
        if ($request->hasFile('image')) {
            $this->images->ImageUploaderwithvariable($request, $article, self::IMAGE_FOLDER, 'image');
        }

        return $this->successResponse($article->refresh(), 200);
    }

    /**
     * Delete an article.
     */
    public function destroy(Article $article): JsonResponse
    {
        $article->delete();
        // Delete the file only after the row is gone, so a failed delete keeps a working image.
        if ($article->image) {
            $this->images->deleteOldImage($article, self::IMAGE_FOLDER);
        }

        return $this->successResponse(['message' => 'Article deleted.', 'title' => $article->title_en], 200);
    }

    /**
     * Drafts and archived articles are for the admin screens only. These routes are
     * public, so the sanctum guard is asked directly for a signed-in admin.
     */
    private function canSee(Request $request, string $status): bool
    {
        return $status === 'published' || AccountAccess::isAdmin($request->user('sanctum'));
    }

    private function pageOrNoContent(LengthAwarePaginator $page): JsonResponse
    {
        return $page->total() === 0
            ? $this->noContentResponse()
            : $this->paginationResponse($page, 200);
    }

    private function listOrNoContent(Collection $articles): JsonResponse
    {
        return $articles->isEmpty()
            ? $this->noContentResponse()
            : $this->successResponse($articles, 200);
    }
}
