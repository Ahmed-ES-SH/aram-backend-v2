<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Keyword;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class KeywordController extends Controller
{
    use ApiResponse;

    /**
     * List keywords, filtered by `query` when given.
     *
     * Arabic letter variants match each other.
     *
     * @unauthenticated
     */
    public function index(Request $request)
    {
        $query = $request->get('query');

        // ✅ إذا تم إرسال query → بحث
        if (! empty($query)) {
            // Normalize the input query
            $normalizedQuery = TextNormalizer::normalizeArabic($query);

            // ✅ SQL normalization expressions for columns
            $normalizedTitle = "LOWER(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(title, 'ة', 'ه'), 'ى', 'ي'), 'أ', 'ا'), 'إ', 'ا'), 'آ', 'ا'), 'ؤ', 'و'))";

            $keywords = Keyword::whereRaw("$normalizedTitle LIKE ?", ['%'.$normalizedQuery.'%'])->get();

            return $this->successResponse($keywords, 200);
        }

        // ✅ إذا لم يتم إرسال query → رجع كل النتائج
        $keywords = Keyword::all();

        return $this->successResponse($keywords, 200);
    }

    /**
     * Add a keyword.
     *
     * Admin only. Titles are unique.
     */
    public function store(Request $request)
    {
        $request->validate([
            'title' => 'required|string|max:255|unique:keywords,title',
        ]);

        $keyword = Keyword::create($request->only('title'));

        return $this->successResponse($keyword, 201);
    }

    /**
     * Delete a keyword.
     *
     * Admin only.
     */
    public function destroy(Keyword $keyword): JsonResponse
    {
        $keyword->delete();

        return $this->successResponse(null, 200, 'The keyword deleted successfully');
    }

    /**
     * Delete a keyword named in the body (old URL).
     *
     * @deprecated Use DELETE /api/dashboard/keywords/{keyword}.
     */
    public function destroyLegacy(Request $request): JsonResponse
    {
        $request->validate(['keyword_id' => 'required|exists:keywords,id']);

        return $this->destroy(Keyword::findOrFail($request->input('keyword_id')));
    }
}
