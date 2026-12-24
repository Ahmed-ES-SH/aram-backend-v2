<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\SearchArticleCategoriesRequest;
use App\Http\Requests\Content\StoreCategoryRequest;
use App\Http\Requests\Content\UpdateCategoryRequest;
use App\Models\ArticleCategory;
use App\Services\Media\ImageService;
use App\Support\Cache\VersionedCache;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Article categories. The list endpoints answer 404 with an empty body when there is
 * nothing to show, as they did before this cleanup, so existing clients keep working.
 */
class ArticleCategoryController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/articleCategories';

    /** Every write to a category drops the cache. */
    private const PUBLIC_CACHE_SECONDS = 600;

    public function __construct(private readonly ImageService $images) {}

    /**
     * List article categories, 30 per page, newest first.
     *
     * @unauthenticated
     */
    public function index(): JsonResponse
    {
        $categories = ArticleCategory::latest()->paginate(30);

        if ($categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($categories, 200);
    }

    /**
     * The 10 newest categories, for the public site.
     *
     * @unauthenticated
     */
    public function publicCategories(): JsonResponse
    {
        return $this->listOrNoContent(VersionedCache::remember(ArticleCategory::BLOG_CACHE, 'categories:newest', self::PUBLIC_CACHE_SECONDS,
            fn () => ArticleCategory::latest()->limit(10)->get()));
    }

    /**
     * Every category, without paging.
     *
     * @unauthenticated
     */
    public function all(): JsonResponse
    {
        return $this->listOrNoContent(VersionedCache::remember(ArticleCategory::BLOG_CACHE, 'categories:all', self::PUBLIC_CACHE_SECONDS,
            fn () => ArticleCategory::latest()->get()));
    }

    /**
     * Search categories by Arabic or English title.
     */
    public function search(SearchArticleCategoriesRequest $request): JsonResponse
    {
        $term = TextNormalizer::normalizeArabic($request->validated('query'));
        $titleAr = TextNormalizer::sqlNormalizeColumn('title_ar');

        $results = ArticleCategory::where(function ($q) use ($term, $titleAr) {
            $q->whereRaw("$titleAr LIKE ?", ["%$term%"])
                ->orWhere('title_en', 'LIKE', "%$term%");
        })->paginate(30);

        return $this->paginationResponse($results, 200);
    }

    /**
     * Create an article category.
     *
     * Send as multipart form data; the image is required.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = new ArticleCategory($request->safe()->except('image'));
        // The image column can't be empty, so the uploader sets it and saves the category.
        $this->images->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER, 'image');
        $category->save();

        return $this->successResponse($category, 201);
    }

    /**
     * Show one category.
     */
    public function show(ArticleCategory $category): JsonResponse
    {
        return $this->successResponse($category, 200);
    }

    /**
     * Update an article category.
     *
     * Send as multipart form data: POST with `_method=PUT`.
     */
    public function update(UpdateCategoryRequest $request, ArticleCategory $category): JsonResponse
    {
        $category->update($request->safe()->except('image'));
        if ($request->hasFile('image')) {
            $this->images->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER, 'image');
        }

        return $this->successResponse($category->refresh(), 200);
    }

    /**
     * Delete a category.
     *
     * Answers 409 while it has articles, because they would be deleted with it.
     */
    public function destroy(ArticleCategory $category): JsonResponse
    {
        if ($category->articles()->exists()) {
            return $this->errorResponse(__('blog.category_has_articles'), 409);
        }

        $category->delete();
        // Delete the file only after the row is gone, so a failed delete keeps a working image.
        $this->images->deleteOldImage($category, self::IMAGE_FOLDER);

        return $this->successResponse(['name' => $category->title_en], 200);
    }

    private function listOrNoContent(Collection $categories): JsonResponse
    {
        return $categories->isEmpty()
            ? $this->noContentResponse()
            : $this->successResponse($categories, 200);
    }
}
