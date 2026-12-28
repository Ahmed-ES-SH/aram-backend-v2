<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreCategoryRequest;
use App\Http\Requests\Content\UpdateActiveStateRequest;
use App\Http\Requests\Content\UpdateCategoryRequest;
use App\Models\Category;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class CategoryController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * List categories with their sub-category and organization counts, newest first.
     *
     * Admins see every row; everyone else sees active ones only.
     * 30 per page; answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function index()
    {
        $Categories = Category::visibleTo(auth('sanctum')->user())->withCount(['sub_categories', 'organizations'])->orderBy('created_at', 'desc')->paginate(30);
        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List categories by state.
     *
     * Admins see every row; everyone else sees active ones only.
     * Send `state` (1 or 0). 30 per page; answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function activeCategories(Request $request)
    {
        $state = $request->state;

        $Categories = Category::visibleTo(auth('sanctum')->user())->withCount(['sub_categories', 'organizations'])
            ->orderBy('created_at', 'desc')
            ->where('is_active', $state)
            ->paginate(30)
            ->withQueryString();

        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List every category with its sub-categories.
     *
     * Admins see every row; everyone else sees active ones only.
     *
     * @unauthenticated
     */
    public function activeCategoriesWithSubCategories()
    {
        $Categories = Category::visibleTo(auth('sanctum')->user())->select('id', 'title_ar', 'title_en', 'image', 'icon_name')->withCount(['sub_categories', 'organizations'])
            ->with(['sub_categories' => fn ($query) => $query->visibleTo(auth('sanctum')->user())])
            ->orderBy('created_at', 'desc')
            ->get();

        if (! $Categories) {
            return $this->noContentResponse();
        }

        return $this->successResponse($Categories, 200);
    }

    /**
     * Search categories by Arabic or English title.
     *
     * Admin only. Send `query`. 30 per page.
     */
    public function search(Request $request)
    {
        $query = $request->validate(['query' => 'required|string|max:255'])['query'];

        $results = Category::with('sub_categories')
            ->withCount(['sub_categories', 'organizations'])
            ->whereTitleLike($query)
            ->paginate(30)
            ->withQueryString();

        return $this->paginationResponse($results, 200);
    }

    /**
     * List categories with their sub-categories, 12 per page.
     *
     * Admins see every row; everyone else sees active ones only.
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function publicCategories()
    {
        $Categories = Category::visibleTo(auth('sanctum')->user())->withCount(['sub_categories', 'organizations'])
            ->with(['sub_categories' => fn ($query) => $query->visibleTo(auth('sanctum')->user())])
            ->orderBy('created_at', 'desc')
            ->paginate(12);
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List every category with its counts, newest first.
     *
     * Admins see every row; everyone else sees active ones only.
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function AllPublicCategories(Request $request)
    {
        $Categories = Category::visibleTo(auth('sanctum')->user())->withCount(['sub_categories', 'organizations'])->orderBy('created_at', 'desc')->get();
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->successResponse($Categories, 200);
    }

    /**
     * Add a category with its image.
     *
     * Admin only. Off until switched on, unless `is_active` is sent.
     */
    public function store(StoreCategoryRequest $request)
    {
        $data = $request->validated();
        $category = new Category;
        $category->fill($data);
        if ($request->has('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/categories', 'image');
        }

        return $this->successResponse($category->refresh(), 201);
    }

    /**
     * Show one category with its organizations.
     *
     * Admin only.
     */
    public function show($id)
    {
        $category = Category::with('organizations:id,title,logo as image')->withCount(['sub_categories'])->findOrFail($id);

        return $this->successResponse($category, 200);
    }

    /**
     * Update a category.
     *
     * Admin only. A new `image` replaces the old one.
     */
    public function update($id, UpdateCategoryRequest $request)
    {
        $category = Category::findOrFail($id);
        // The uploader replaces the image, and needs the old value to delete its file.
        $category->update($request->safe()->except('image'));
        if ($request->has('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/categories');
        }
        $category->load('sub_categories');

        return $this->successResponse($category, 200);
    }

    /**
     * Turn a category on or off.
     *
     * Admin only. Send `is_active`.
     */
    public function updateState($id, UpdateActiveStateRequest $request)
    {
        $category = Category::findOrFail($id);
        $category->update(['is_active' => $request->boolean('is_active')]);

        return $this->successResponse($category->fresh('sub_categories'), 200);
    }

    /**
     * Delete a category with its sub-categories, and all their images.
     *
     * Admin only. Answers 409 while it is the category of an offer or a coupon, because they would be deleted with it.
     */
    public function destroy($id)
    {
        $category = Category::findOrFail($id);

        if ($category->offers()->exists() || $category->coupons()->exists()) {
            return $this->errorResponse(__('content.category_in_use'), 409);
        }

        // The database deletes the sub-categories with their parent, so read their images first.
        $subCategoryImages = $category->sub_categories()->pluck('image');

        $category->delete();

        $this->imageservice->deleteStored([$category->image], 'images/categories');
        $this->imageservice->deleteStored($subCategoryImages, 'images/subcategories');

        return $this->successResponse(['name' => $category->title_en], 200);
    }
}
