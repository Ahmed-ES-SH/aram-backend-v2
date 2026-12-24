<?php

namespace App\Http\Controllers\Cards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cards\ListCardCategoriesRequest;
use App\Http\Requests\Cards\SearchCardCategoriesRequest;
use App\Http\Requests\Cards\UpdateCardCategoryStateRequest;
use App\Http\Requests\Content\StoreCategoryRequest;
use App\Http\Requests\Content\UpdateCategoryRequest;
use App\Models\CardCategory;
use App\Models\OwnedCard;
use App\Services\Media\ImageService;
use App\Support\Cache\VersionedCache;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;

/**
 * Card categories. The list endpoints answer 404 with an empty body when there is
 * nothing to show. That is how they answered before this cleanup, and it is kept so
 * existing clients keep working.
 */
class CardCategoryController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/cardcategories';

    /** Every write to a card, category, benefit or keyword drops the cache. */
    private const PUBLIC_CACHE_SECONDS = 600;

    public function __construct(private readonly ImageService $images) {}

    /**
     * List card categories, 30 per page, newest first.
     *
     * Send `is_active` to list only active or only inactive categories.
     *
     * @unauthenticated
     */
    public function index(ListCardCategoriesRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $categories = CardCategory::withCount('cards')
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->latest()
            ->paginate(30);

        if ($categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($categories, 200);
    }

    /**
     * The 12 newest active categories, for the public site.
     *
     * @unauthenticated
     */
    public function publicCategories(): JsonResponse
    {
        $categories = VersionedCache::remember(CardCategory::CARDS_CACHE, 'public-categories', self::PUBLIC_CACHE_SECONDS,
            fn () => CardCategory::withCount('cards')
                ->where('is_active', true)
                ->latest()
                ->limit(12)
                ->get());

        return $this->listOrNoContent($categories);
    }

    /**
     * Every category, active or not, without paging.
     *
     * @unauthenticated
     */
    public function all(): JsonResponse
    {
        return $this->listOrNoContent(CardCategory::withCount('cards')->latest()->get());
    }

    /**
     * Search categories by Arabic or English title.
     */
    public function search(SearchCardCategoriesRequest $request): JsonResponse
    {
        $term = TextNormalizer::normalizeArabic($request->validated('query'));
        $titleAr = TextNormalizer::sqlNormalizeColumn('title_ar');

        $results = CardCategory::withCount('cards')
            ->where(function ($q) use ($term, $titleAr) {
                $q->whereRaw("$titleAr LIKE ?", ["%$term%"])
                    ->orWhere('title_en', 'LIKE', "%$term%");
            })
            ->paginate(30);

        return $this->paginationResponse($results, 200);
    }

    /**
     * Create a card category.
     *
     * Send as multipart form data; the image is required. The category stays off unless `is_active` is sent.
     */
    public function store(StoreCategoryRequest $request): JsonResponse
    {
        $category = new CardCategory($request->safe()->except('image'));
        // The image column can't be empty, so the uploader sets it and saves the category.
        $this->images->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER, 'image');
        $category->save();

        return $this->successResponse($category->refresh(), 201);
    }

    /**
     * Show one category with its cards.
     */
    public function show(CardCategory $category): JsonResponse
    {
        return $this->successResponse($category->load('cards'), 200);
    }

    /**
     * Update a card category.
     *
     * Send as multipart form data: POST with `_method=PUT`.
     */
    public function update(UpdateCategoryRequest $request, CardCategory $category): JsonResponse
    {
        // The uploader sets the new image and deletes the old file, whose URL it reads from the category.
        $category->update($request->safe()->except('image'));
        if ($request->hasFile('image')) {
            $this->images->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER, 'image');
        }

        return $this->successResponse($category->refresh(), 200);
    }

    /**
     * Turn a category on or off for the public site.
     */
    public function updateState(UpdateCardCategoryStateRequest $request, CardCategory $category): JsonResponse
    {
        $category->update($request->validated());

        return $this->successResponse($category->refresh()->load('cards'), 200);
    }

    /**
     * Delete a card category, its cards and their images.
     *
     * The database deletes the category's cards too (cards.category_id cascades). Answers 409
     * once any of those cards has been bought: deactivate the category instead.
     */
    public function destroy(CardCategory $category): JsonResponse
    {
        if (OwnedCard::whereIn('card_id', $category->cards()->select('id'))->exists()) {
            return $this->errorResponse('A card in this category has been bought, so the category can only be deactivated.', 409);
        }

        $cardImages = $category->cards()->pluck('image');
        $category->delete();

        // After the rows are gone, so a failed delete doesn't leave a category or a card without its image.
        $this->images->deleteStored([$category->image], self::IMAGE_FOLDER);
        $this->images->deleteStored($cardImages, CardController::IMAGE_FOLDER);

        return $this->successResponse(['name' => $category->title_en], 200);
    }

    private function listOrNoContent(Collection $categories): JsonResponse
    {
        return $categories->isEmpty()
            ? $this->noContentResponse()
            : $this->successResponse($categories, 200);
    }
}
