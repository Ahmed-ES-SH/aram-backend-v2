<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreSubCategoryRequest;
use App\Http\Requests\Content\UpdateSubCategoryRequest;
use App\Models\SubCategory;
use App\Services\Media\ImageService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class SubCategoryController extends Controller
{
    use ApiResponse;

    protected $imageservice;

    public function __construct(ImageService $imageService)
    {
        $this->imageservice = $imageService;
    }

    /**
     * List sub-categories with their parent, newest first.
     *
     * Admins see every row; everyone else sees active ones only.
     * 30 per page; answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function index()
    {
        $Categories = SubCategory::visibleTo(auth('sanctum')->user())->orderBy('created_at', 'desc')->with('parent')->paginate(30);
        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List one category's sub-categories.
     *
     * Admins see every row; everyone else sees active ones only.
     * Send `parent_id`, and `query` to filter by title. 12 per page; answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function getSubCategoriesByParent(Request $request)
    {
        $request->validate([
            'parent_id' => 'required|exists:categories,id',
            'query' => 'nullable|string|max:255',
        ]);

        $categories = SubCategory::visibleTo(auth('sanctum')->user())->with('parent:id,image,title_en')->withCount('organizations')->where('parent_id', $request->parent_id);

        if (filled($request->query('query'))) {
            $categories->whereTitleLike((string) $request->query('query'));
        }

        $categories = $categories->orderBy('created_at', 'desc')->paginate(12);

        if ($categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($categories, 200);
    }

    /**
     * Search sub-categories by Arabic or English title.
     *
     * Admin only. Send `query`. 30 per page.
     */
    public function search(Request $request)
    {
        $query = $request->input('query');

        if (! $query) {
            return $this->errorResponse(['message' => 'يرجى إدخال كلمة البحث.'], 422);
        }

        $results = SubCategory::with('parent')->whereTitleLike($query)->paginate(30);

        return $this->paginationResponse($results, 200);
    }

    /**
     * List sub-categories by state.
     *
     * Admin only. Send `state` (1 or 0). 30 per page; answers 404 when there are none.
     */
    public function activeSubCategories(Request $request)
    {
        $state = $request->state;

        $Categories = SubCategory::orderBy('created_at', 'desc')->where('is_active', $state)->paginate(30);
        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List active sub-categories, 15 per page.
     *
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function publicSubCategories()
    {
        $Categories = SubCategory::orderBy('created_at', 'desc')->where('is_active', true)->paginate(15);
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    /**
     * List every sub-category, newest first.
     *
     * Admins see every row; everyone else sees active ones only.
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function AllSubCategories()
    {
        $Categories = SubCategory::visibleTo(auth('sanctum')->user())->orderBy('created_at', 'desc')->get();
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->successResponse($Categories, 200);
    }

    /**
     * Add a sub-category.
     *
     * Admin only.
     */
    public function store(StoreSubCategoryRequest $request)
    {
        $data = $request->validated();
        $category = new SubCategory;
        $category->fill($data);
        if ($request->has('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/subcategories', 'image');
        }

        return $this->successResponse($category, 201);
    }

    /**
     * Show one sub-category.
     *
     * Admin only.
     */
    public function show($id)
    {
        $category = SubCategory::findOrFail($id);

        return $this->successResponse($category, 200);
    }

    /**
     * Update a sub-category.
     *
     * Admin only.
     */
    public function update($id, UpdateSubCategoryRequest $request)
    {
        $category = SubCategory::findOrFail($id);
        $data = $request->validated();
        $category->update($data);
        if ($request->has('image')) {
            $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/subcategories');
        }

        return $this->successResponse($category->fresh(), 200);
    }

    /**
     * Turn a sub-category on or off.
     *
     * Admin only. Send `is_active`.
     */
    public function updateState($id, Request $request)
    {
        $category = SubCategory::findOrFail($id);

        // Get the new value of is_active from the request
        $is_active = $request->is_active;

        // Update using correct array syntax
        $category->update([
            'is_active' => $is_active,
        ]);

        // Return the fresh updated model
        return $this->successResponse($category->fresh(), 200);
    }

    /**
     * Delete a sub-category and its image.
     *
     * Admin only.
     */
    public function destroy($id)
    {
        $Category = SubCategory::findOrFail($id);

        if ($Category->image) {
            $this->imageservice->deleteOldImage($Category, 'images/subcategories');
        }

        $Category->delete();

        return $this->successResponse($Category, 200);
    }
}
