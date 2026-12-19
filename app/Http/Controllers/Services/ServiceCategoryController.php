<?php

namespace App\Http\Controllers\Services;

use App\Http\Controllers\Controller;
use App\Http\Requests\Content\StoreCategoryRequest;
use App\Http\Requests\Content\UpdateCategoryRequest;
use App\Models\ServiceCategory;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;

class ServiceCategoryController extends Controller
{
    use ApiResponse;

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
            $Categories = $this->visibleCategories()->orderBy('created_at', 'desc')->paginate(30);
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
                return $this->errorResponse([
                    'message' => 'يرجى إدخال كلمة البحث.',
                ], 422);
            }

            // ✅ Normalize Arabic letters
            $normalizedQuery = TextNormalizer::normalizeArabic($query);

            // ✅ SQL replace chain to normalize Arabic columns
            $normalizedSql = TextNormalizer::sqlNormalizeColumn('title_ar');
            // ✅ Execute manual query
            $results = ServiceCategory::where(function ($q) use ($normalizedQuery, $normalizedSql) {
                $q->whereRaw("$normalizedSql LIKE ?", ["%$normalizedQuery%"])
                    ->orWhere('title_en', 'LIKE', "%$normalizedQuery%");
            })->paginate(30);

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
            $Categories = $this->visibleCategories()->orderBy('created_at', 'desc')->get();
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
        try {
            $data = $request->validated();
            $category = new ServiceCategory;
            $category->fill($data);
            if ($request->has('image')) {
                $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/cardcategories', 'image');
            }

            return $this->successResponse($category, 201);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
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
        try {
            $category = ServiceCategory::findOrFail($id);
            $data = $request->validated();
            $category->update($data);
            if ($request->has('image')) {
                $this->imageservice->ImageUploaderwithvariable($request, $category, 'images/cardcategories');
            }
            $category->fresh();

            return $this->successResponse($category, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Turn a service category on or off.
     *
     * Admin only. Send `is_active`.
     */
    public function updateState($id, Request $request)
    {
        try {
            $category = ServiceCategory::findOrFail($id);

            // Get the new value of is_active from the request
            $is_active = $request->is_active;

            // Update using correct array syntax
            $category->update([
                'is_active' => $is_active,
            ]);

            $category->fresh();

            // Return the fresh updated model
            return $this->successResponse($category, 200);
        } catch (\Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Delete a service category and its image.
     *
     * Admin only. Answers 400 while services still use it.
     */
    public function destroy($id)
    {
        try {
            $articleCategory = ServiceCategory::findOrFail($id);

            if ($articleCategory->image) {
                $this->imageservice->deleteOldImage($articleCategory, 'images/cardcategories');
            }

            $articleCategory->delete();

            return $this->successResponse(['name' => $articleCategory->title_en], 200);
        } catch (QueryException $e) {
            // 1451 = Cannot delete or update a parent row: a foreign key constraint fails
            if ($e->errorInfo[1] == 1451) {
                return $this->errorResponse(
                    'لا يمكن حذف القسم لأنه مرتبط ببطاقات أخرى.',
                    400
                );
            }

            return $this->errorResponse('حدث خطأ في قاعدة البيانات.', 500);
        } catch (\Exception $e) {
            return $this->errorResponse('حدث خطأ غير متوقع.', 500);
        }
    }

    /**
     * Admins see every category; everyone else sees active ones only.
     */
    private function visibleCategories(): Builder
    {
        return AccountAccess::isAdmin(auth('sanctum')->user())
            ? ServiceCategory::query()
            : ServiceCategory::where('is_active', true);
    }
}
