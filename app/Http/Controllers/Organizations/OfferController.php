<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOfferRequest;
use App\Http\Requests\Organizations\UpdateOfferRequest;
use App\Models\Offer;
use App\Models\Organization;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class OfferController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * List all offers for the admin screen, 12 a page.
     *
     * Filters: query, status, category_id, discount_type, start_date and end_date. per_page is at most 100.
     */
    public function index(Request $request)
    {
        $this->validatePageSize($request, 'per_page');

        try {
            $query = $request->get('query', '');

            // ✅ Normalize the input query
            $normalizedQuery = TextNormalizer::normalizeArabic($query);

            // ✅ SQL normalization expressions for columns
            $normalizedTitle = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(title, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";
            $normalizedDescription = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(description, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";

            // ✅ Start building the query
            $builder = Offer::with(['organization:id,title,description,image,rating', 'category', 'categories'])
                ->when($query, function ($q) use ($normalizedQuery, $normalizedTitle, $normalizedDescription) {
                    $q->where(function ($subQ) use ($normalizedQuery, $normalizedTitle, $normalizedDescription) {
                        $subQ->whereRaw("$normalizedTitle LIKE ?", ["%$normalizedQuery%"])
                            ->orWhereRaw("$normalizedDescription LIKE ?", ["%$normalizedQuery%"]);
                    });
                })
                ->when($request->filled('status'), function ($q) use ($request) {
                    $q->where('status', $request->status);
                })
                ->when($request->filled('category_id'), function ($q) use ($request) {
                    $q->filterByCategories($request->category_id);
                })
                ->when($request->filled('discount_type'), function ($q) use ($request) {
                    $q->where('discount_type', $request->discount_type);
                })
                ->when($request->filled('start_date') || $request->filled('end_date'), function ($q) use ($request) {
                    $dateFrom = $request->get('start_date');
                    $dateTo = $request->get('end_date');

                    // لو الاتنين موجودين
                    if ($dateFrom && $dateTo) {
                        $q->where(function ($subQ) use ($dateFrom, $dateTo) {
                            $subQ->whereBetween('start_date', [$dateFrom, $dateTo])
                                ->orWhereBetween('end_date', [$dateFrom, $dateTo]);
                        });
                    }
                    // لو بس dateFrom موجود
                    elseif ($dateFrom) {
                        $q->where(function ($subQ) use ($dateFrom) {
                            $subQ->where('start_date', '>=', $dateFrom)
                                ->orWhere('end_date', '>=', $dateFrom);
                        });
                    }
                    // لو بس dateTo موجود
                    elseif ($dateTo) {
                        $q->where(function ($subQ) use ($dateTo) {
                            $subQ->where('start_date', '<=', $dateTo)
                                ->orWhere('end_date', '<=', $dateTo);
                        });
                    }
                });

            // ✅ Apply pagination
            $perPage = $request->get('per_page', 12); // default = 10
            $offers = $builder->paginate($perPage);

            return $this->paginationResponse($offers, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List the current offers of published organizations, 10 a page.
     *
     * query searches title and description; category filters by category; sort_by is newest, popular,
     * expiring or discount. per_page is at most 100.
     *
     * @unauthenticated
     */
    public function publicIndex(Request $request)
    {
        $this->validatePageSize($request, 'per_page');

        try {
            $query = $request->get('query', '');
            $sortBy = $request->get('sort_by', 'newest'); // Default to newest

            // ✅ Normalize the input query
            $normalizedQuery = TextNormalizer::normalizeArabic($query);

            // ✅ SQL normalization expressions for columns
            $normalizedTitle = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(title, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";
            $normalizedDescription = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(description, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";

            // ✅ Start building the query
            $builder = Offer::with(['organization:id,title,description,image,rating', 'category:id,title_en,title_ar,bg_color,icon_name', 'categories'])
                ->publiclyVisible()
                ->when($query, function ($q) use ($normalizedQuery, $normalizedTitle, $normalizedDescription) {
                    $q->where(function ($subQ) use ($normalizedQuery, $normalizedTitle, $normalizedDescription) {
                        $subQ->whereRaw("$normalizedTitle LIKE ?", ["%$normalizedQuery%"])
                            ->orWhereRaw("$normalizedDescription LIKE ?", ["%$normalizedQuery%"]);
                    });
                })
                ->when($request->filled('category'), function ($q) use ($request) {
                    $q->filterByCategories($request->category);
                });

            // ✅ Apply sorting based on sort_by parameter
            switch ($sortBy) {
                case 'newest':
                    $builder->orderBy('created_at', 'desc');
                    break;

                case 'popular':
                    // Assuming you have a 'popularity' column or using number_of_uses
                    $builder->orderBy('number_of_uses', 'desc');
                    break;

                case 'expiring':
                    // Order by closest end_date (soonest to expire first)
                    $builder->orderBy('end_date', 'asc');
                    break;

                    // Alternative discount sorting logic for mixed discount types
                case 'discount':
                    // For mixed discount types, we need to handle them differently
                    $builder->orderByRaw("
        CASE
            WHEN discount_type = 'percentage' THEN CAST(discount_value AS DECIMAL(10,2))
            WHEN discount_type = 'fixed' THEN CAST(discount_value AS DECIMAL(10,2)) / 10
            ELSE 0
        END DESC
    ");
                    break;

                default:
                    $builder->orderBy('created_at', 'desc');
                    break;
            }

            // ✅ Pagination
            $offers = $builder->paginate($request->get('per_page', 10));

            return $this->paginationResponse($offers, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List an organization's active, unexpired offers, biggest discount first.
     *
     * limit is the page size, 10 by default and at most 100. Answers 404 with no body when there are none.
     *
     * @unauthenticated
     */
    public function forOrganization(Request $request, Organization $organization)
    {
        $this->validatePageSize($request, 'limit');
        $id = $organization->id;

        try {
            // Get pagination limit (default 10 if not provided)
            $limit = $request->input('limit', 10);

            // Get active offers for the organization
            $offers = Offer::where('organization_id', $id)
                ->publiclyVisible()
                ->with(['organization:id,title,description,image,rating', 'category:id,title_en,title_ar,bg_color,icon_name', 'categories'])
                ->orderByRaw("
                CASE
                    WHEN discount_type = 'percentage' THEN CAST(discount_value AS DECIMAL(10,2))
                    WHEN discount_type = 'fixed' THEN CAST(discount_value AS DECIMAL(10,2)) / 10
                    ELSE 0
                END DESC
            ") // ✅ Sort by discount logic
                ->paginate($limit);

            // If no offers found
            if ($offers->total() === 0) {
                return $this->noContentResponse();
            }

            if ($request->has('limit') && ! $request->has('page')) {
                return $this->successResponse($offers->items(), 200);
            }

            // Return paginated data
            return $this->paginationResponse($offers, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List all of an organization's offers, whatever their status, 12 a page.
     *
     * Only the organization itself or an admin may read them. Answers 404 with no body when there are none.
     */
    public function allForOrganization(Request $request, Organization $organization)
    {
        return $this->organizationOffers($request, $organization->id);
    }

    /**
     * Deprecated shape of allForOrganization(): the organization id comes in the query.
     */
    public function allForOrganizationLegacy(Request $request)
    {
        $request->validate([
            'id' => 'required|exists:organizations,id',
        ]);

        return $this->organizationOffers($request, (int) $request->id);
    }

    private function organizationOffers(Request $request, int $organizationId)
    {
        if (! AccountAccess::canManage($request->user(), 'organization', $organizationId)) {
            return $this->errorResponse('You can only list your own offers.', 403);
        }

        try {
            $offers = Offer::with(['category', 'categories', 'organization:id,title,description,image,rating'])
                ->where('organization_id', $organizationId)
                ->orderByDesc('created_at')
                ->paginate(12);

            if ($offers->total() === 0) {
                return $this->noContentResponse();
            }

            return $this->paginationResponse($offers, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Create an offer for an organization.
     *
     * The organization itself or an admin may add one. Send as multipart/form-data with an image.
     */
    public function store(StoreOfferRequest $request)
    {
        try {

            $data = $request->safe()->except('image');

            $offer = Offer::create($data);

            // التعامل مع الصورة الرئيسية
            if ($request->hasFile('image')) {
                $this->imageservice->ImageUploaderwithvariable($request, $offer, 'images/offers', 'image');
            }

            if (isset($data['categories'])) {
                $offer->categories()->sync($data['categories']);
            }

            return $this->successResponse($offer->load('categories'), 201);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Show one offer with its category ids and organization.
     *
     * An offer the public cannot see answers 404, except to its organization and to admins.
     */
    public function show(Request $request, Offer $offer)
    {
        $managesIt = AccountAccess::canManage($request->user(), 'organization', (int) $offer->organization_id);

        if (! $managesIt && ! Offer::publiclyVisible()->whereKey($offer->id)->exists()) {
            return $this->errorResponse('Offer not found.', 404);
        }

        try {
            $offer->load([
                'category',
                'categories:id',
                'organization:id,title,description,image,rating',
            ]);

            $offer->setRelation(
                'categories',
                $offer->categories->pluck('id')->values()
            );

            return $this->successResponse($offer, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Update an offer.
     *
     * Send as multipart/form-data with _method=PUT when it carries an image.
     */
    public function update(UpdateOfferRequest $request, Offer $offer)
    {
        try {
            $offer->load(['category', 'categories', 'organization:id,title,description,image,rating']);
            $data = $request->safe()->except('image');

            $offer->update($data);

            // التعامل مع الصورة الرئيسية
            if ($request->hasFile('image')) {
                $this->imageservice->ImageUploaderwithvariable($request, $offer, 'images/offers', 'image');
            }

            if (isset($data['categories'])) {
                $offer->categories()->sync($data['categories']);
            }

            return $this->successResponse($offer->load('categories'), 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Change an offer's status to waiting, active or expired.
     */
    public function updateStatus(Request $request, Offer $offer)
    {
        $validated = $request->validate([
            'status' => ['required', 'string', 'in:waiting,active,expired'],
        ]);

        $offer->update(['status' => $validated['status']]);

        return $this->successResponse($offer, 200, 'Offer status updated successfully.');
    }

    /**
     * Delete an offer and its image.
     */
    public function destroy(Offer $offer)
    {
        try {
            if (! empty($offer->image)) {
                $this->imageservice->deleteOldImage($offer, 'images/offers');
            }

            $offer->delete();

            return $this->successResponse([], 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    private function validatePageSize(Request $request, string $field): void
    {
        $request->validate([$field => 'nullable|integer|min:1|max:100']);
    }
}
