<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreCategoryRequest;
use App\Http\Requests\Content\UpdateActiveStateRequest;
use App\Http\Requests\Content\UpdateCategoryRequest;
use App\Models\ServiceCategory;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class ServiceCategoryController extends Controller
{
    use ApiResponse;

    /** Shared with the card categories. */
    private const IMAGE_FOLDER = 'images/cardcategories';

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * List service categories, newest first.
     *
     * Active ones only, unless the caller is an admin. 30 per page; answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function index()
    {
        try {
            $Categories = ServiceCategory::visibleTo(auth('sanctum')->user())->orderBy('created_at', 'desc')->paginate(30);
            if ($Categories->total() === 0) {
                return $this->noContentResponse();
            }

            return $this->paginationResponse($Categories, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Search service categories by Arabic or English title.
     *
     * Admin only. Send `query`; Arabic letter variants match each other. 30 per page.
     */
    public function search(Request $request)
    {
        try {
            $query = $request->input('query');

            if (! $query) {
                return $this->errorResponse(__('services.search_term_required'), 422);
            }

            $results = ServiceCategory::whereTitleLike($query)->paginate(30);

            return $this->paginationResponse($results, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List the 12 newest active service categories.
     *
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function publicCategories()
    {
        try {
            $Categories = ServiceCategory::orderBy('created_at', 'desc')->where('is_active', true)->limit(12)->get();
            if ($Categories->isEmpty()) {
                return $this->noContentResponse();
            }

            return $this->successResponse($Categories, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List every service category, newest first.
     *
     * Active ones only, unless the caller is an admin. Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function AllCategories()
    {
        try {
            $Categories = ServiceCategory::visibleTo(auth('sanctum')->user())->orderBy('created_at', 'desc')->get();
            if ($Categories->isEmpty()) {
                return $this->noContentResponse();
            }

            return $this->successResponse($Categories, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Add a service category with its image.
     *
     * Admin only.
     */
    public function store(StoreCategoryRequest $request)
    {
        $category = new ServiceCategory($request->safe()->except('image'));
        // The upload saves the row.
        $this->imageservice->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER);

        return $this->successResponse($category->refresh(), 201);
    }

    /**
     * Show one service category.
     *
     * Admin only.
     */
    public function show($id)
    {
        return $this->successResponse(ServiceCategory::findOrFail($id), 200);
    }

    /**
     * Update a service category.
     *
     * Admin only. A new `image` replaces the old one.
     */
    public function update($id, UpdateCategoryRequest $request)
    {
        $category = ServiceCategory::findOrFail($id);
        $category->update($request->safe()->except('image'));
        $this->imageservice->ImageUploaderwithvariable($request, $category, self::IMAGE_FOLDER);

        return $this->successResponse($category, 200);
    }

    /**
     * Turn a service category on or off.
     *
     * Admin only. Send `is_active`.
     */
    public function updateState($id, UpdateActiveStateRequest $request)
    {
        $category = ServiceCategory::findOrFail($id);
        $category->update(['is_active' => $request->boolean('is_active')]);

        return $this->successResponse($category->fresh(), 200);
    }

    /**
     * Delete a service category and its image.
     *
     * Admin only. Its service pages stay, without a category.
     */
    public function destroy($id)
    {
        $category = ServiceCategory::findOrFail($id);
        $category->delete();
        $this->imageservice->deleteStored([$category->image], self::IMAGE_FOLDER);

        return $this->successResponse(['name' => $category->title_en], 200);
    }
}
