<?php

namespace App\Http\Controllers\Cards;

use App\Http\Controllers\Controller;
use App\Http\Requests\Cards\ListCardsRequest;
use App\Http\Requests\Cards\ListPublicCardsRequest;
use App\Http\Requests\Cards\StoreCardRequest;
use App\Http\Requests\Cards\UpdateCardRequest;
use App\Models\Card;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Cache\VersionedCache;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

/**
 * Membership cards: the public catalogue and the admin screens that manage it.
 */
class CardController extends Controller
{
    use ApiResponse;

    public const IMAGE_FOLDER = 'images/cards';

    /** Every write to a card, category, benefit or keyword drops the cache. */
    private const PUBLIC_CACHE_SECONDS = 600;

    public function __construct(private readonly ImageService $images) {}

    /**
     * List cards for the admin dashboard.
     *
     * Newest first, 12 per page. Includes inactive cards unless `active` is sent.
     */
    public function index(ListCardsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $cards = Card::query()
            ->withCount(['keywords', 'benefits'])
            ->with(['keywords:id,title', 'category'])
            ->when($filters['query'] ?? null, fn ($q, $term) => $q->search($term))
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when(array_key_exists('active', $filters), fn ($q) => $q->where('active', $filters['active']))
            // Zero is a filter too, so these check for null rather than for a truthy value.
            ->when(isset($filters['min_price']), fn ($q) => $q->where('price', '>=', $filters['min_price']))
            ->when(isset($filters['max_price']), fn ($q) => $q->where('price', '<=', $filters['max_price']))
            ->when($filters['duration'] ?? null, fn ($q, $duration) => $q->where('duration', $duration))
            ->when(
                isset($filters['number_of_promotional_purchases']),
                fn ($q) => $q->where('number_of_promotional_purchases', $filters['number_of_promotional_purchases'])
            )
            ->latest()
            ->paginate(12);

        return $this->paginationResponse($cards, 200);
    }

    /**
     * List active cards for the public site.
     *
     * Cards of a switched-off category are left out. Sorted by the admin's `order`, with cards that
     * have none last, then newest first. `limit` sets the page size (default 12).
     *
     * @unauthenticated
     */
    public function publicCards(ListPublicCardsRequest $request): JsonResponse
    {
        $filters = $request->validated();

        $cards = Card::onPublicSite()
            ->withCount(['keywords', 'benefits'])
            ->with(['keywords:id,title'])
            ->when($filters['category_id'] ?? null, fn ($q, $id) => $q->where('category_id', $id))
            ->when($filters['query'] ?? null, fn ($q, $term) => $q->search($term))
            ->inDisplayOrder()
            ->paginate($filters['limit'] ?? 12);

        return $this->paginationResponse($cards, 200);
    }

    /**
     * The first eight active cards, with their benefits, for the home page.
     *
     * @unauthenticated
     */
    public function featured(): JsonResponse
    {
        $cards = VersionedCache::remember(Card::CARDS_CACHE, 'featured', self::PUBLIC_CACHE_SECONDS, fn () => Card::onPublicSite()
            ->with(['keywords:id,title', 'benefits'])
            ->inDisplayOrder()
            ->take(8)
            ->get());

        return $this->successResponse($cards, 200);
    }

    /**
     * Show one card with its benefits, keywords and category. A switched-off card, or one in a
     * switched-off category, answers 404, except to admins.
     *
     * @unauthenticated
     */
    public function show(Card $card): JsonResponse
    {
        $card->load(['benefits', 'keywords', 'category'])->loadCount('benefits');
        $isOnSale = $card->active && $card->category->is_active;

        // A switched-off card is being prepared or was withdrawn: only admins see it.
        if (! $isOnSale && ! AccountAccess::isAdmin(auth('sanctum')->user())) {
            return $this->errorResponse('Card not found.', 404);
        }

        return $this->successResponse($card, 200);
    }

    /**
     * Create a card.
     *
     * Send as multipart form data. `benefits` and `keywords` may be sent as JSON strings.
     */
    public function store(StoreCardRequest $request): JsonResponse
    {
        $data = $request->safe()->except('image');

        $card = DB::transaction(function () use ($request, $data) {
            $card = new Card($data);
            // The image column can't be empty, so the uploader sets it and saves the card.
            $this->images->ImageUploaderwithvariable($request, $card, self::IMAGE_FOLDER, 'image');
            $card->save();

            $this->replaceBenefits($card, $data['benefits'] ?? []);
            // sync(), unlike attach(), takes a keyword sent twice as one.
            $card->keywords()->sync(array_column($data['keywords'] ?? [], 'id'));

            return $card;
        });

        return $this->successResponse($card->load(['benefits', 'keywords']), 201);
    }

    /**
     * Update a card.
     *
     * Send as multipart form data: POST with `_method=PUT`. Sending `benefits` or `keywords`
     * replaces the whole list.
     */
    public function update(UpdateCardRequest $request, Card $card): JsonResponse
    {
        // The uploader sets the new image and deletes the old file, whose URL it reads from the card.
        $data = $request->safe()->except('image');

        DB::transaction(function () use ($request, $data, $card) {
            $card->fill($data);
            if ($request->hasFile('image')) {
                $this->images->ImageUploaderwithvariable($request, $card, self::IMAGE_FOLDER, 'image');
            }
            $card->save();

            if (array_key_exists('benefits', $data)) {
                $this->replaceBenefits($card, $data['benefits']);
            }
            if (array_key_exists('keywords', $data)) {
                $card->keywords()->sync(array_column($data['keywords'], 'id'));
            }
        });

        return $this->successResponse($card->load(['benefits', 'keywords']), 200);
    }

    /**
     * Delete a card with its image, benefits and keyword links.
     *
     * Answers 409 once anyone has bought the card: deactivate it instead.
     */
    public function destroy(Card $card): JsonResponse
    {
        if ($card->ownedCards()->exists()) {
            return $this->errorResponse('This card has been bought, so it can only be deactivated.', 409);
        }

        DB::transaction(function () use ($card) {
            $card->benefits()->delete();
            $card->keywords()->detach();
            $card->delete();
        });

        // After the rows are gone, so a failed delete doesn't leave a card without its image.
        if ($card->image) {
            $this->images->deleteOldImage($card, self::IMAGE_FOLDER);
        }

        return $this->successResponse(null, 200, 'Card deleted successfully');
    }

    /**
     * @param  list<array{title: string}>  $benefits
     */
    private function replaceBenefits(Card $card, array $benefits): void
    {
        $card->benefits()->delete();
        $card->benefits()->createMany(
            array_map(fn (array $benefit) => ['title' => $benefit['title']], $benefits)
        );
    }
}
