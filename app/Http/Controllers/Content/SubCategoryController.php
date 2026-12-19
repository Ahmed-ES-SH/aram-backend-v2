<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreSubCategoryRequest;
use App\Http\Requests\Content\UpdateSubCategoryRequest;
use App\Models\SubCategory;
use App\Services\Media\ImageService;
use App\Support\Helpers\TextNormalizer;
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
     * Display a listing of the resource.
     */
    public function index()
    {
        $Categories = SubCategory::orderBy('created_at', 'desc')->with('parent')->paginate(30);
        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    public function getSubCategoriesByParent(Request $request)
    {
        $request->validate([
            'parent_id' => 'required|exists:categories,id',
            'query' => 'nullable|string|max:255',
        ]);

        $categories = SubCategory::with('parent:id,image,title_en')->withCount('organizations')->where('parent_id', $request->parent_id);

        if (! empty($request->query('query'))) {
            $query = $request->query('query', ''); // default string

            // ✅ Normalize Arabic search term
            $normalizedQuery = TextNormalizer::normalizeArabic($query);

            // ✅ SQL normalize for Arabic column
            $normalizedSql = TextNormalizer::sqlNormalizeColumn('title_ar');

            // ✅ Fulltext search
            $categories->where(function ($q) use ($normalizedQuery, $normalizedSql, $query) {
                $q->whereRaw('MATCH(title_en) AGAINST (? IN BOOLEAN MODE)', [$query])
                    ->orWhereRaw("MATCH($normalizedSql) AGAINST (? IN BOOLEAN MODE)", [$normalizedQuery]);
            });
        }

        $categories = $categories->orderBy('created_at', 'desc')->paginate(12);

        if ($categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($categories, 200);
    }

    public function search(Request $request)
    {
        $query = $request->input('query');

        if (! $query) {
            return $this->errorResponse(['message' => 'يرجى إدخال كلمة البحث.'], 422);
        }

        $normalizedQuery = TextNormalizer::normalizeArabic($query);
        $normalizedSql = TextNormalizer::sqlNormalizeColumn('title_ar');

        $results = SubCategory::with('parent')
            ->where(function ($q) use ($normalizedQuery, $normalizedSql) {
                $q->whereRaw("$normalizedSql LIKE ?", ["%$normalizedQuery%"])
                    ->orWhere('title_en', 'LIKE', "%$normalizedQuery%");
            })->paginate(30);

        return $this->paginationResponse($results, 200);
    }

    public function activeSubCategories(Request $request)
    {
        $state = $request->state;

        $Categories = SubCategory::orderBy('created_at', 'desc')->where('is_active', $state)->paginate(30);
        if ($Categories->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    public function publicSubCategories()
    {
        $Categories = SubCategory::orderBy('created_at', 'desc')->where('is_active', true)->paginate(15);
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($Categories, 200);
    }

    public function AllSubCategories()
    {
        $Categories = SubCategory::orderBy('created_at', 'desc')->get();
        if ($Categories->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->successResponse($Categories, 200);
    }

    /**
     * Store a newly created resource in storage.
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
     * Display the specified resource.
     */
    public function show($id)
    {
        $category = SubCategory::findOrFail($id);

        return $this->successResponse($category, 200);
    }

    /**
     * Update the specified resource in storage.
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
     * Remove the specified resource from storage.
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
