<?php

namespace App\Http\Controllers\Blog;

use App\Http\Controllers\Controller;
use App\Http\Requests\Blog\ListTagsRequest;
use App\Models\Tag;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;

class TagController extends Controller
{
    use ApiResponse;

    /**
     * Article tags, newest first.
     *
     * Send `limit` (1 to 100) for that many tags in one list; otherwise tags come in pages of 40.
     *
     * @unauthenticated
     */
    public function index(ListTagsRequest $request): JsonResponse
    {
        $limit = (int) $request->validated('limit');

        if ($limit > 0) {
            return $this->successResponse(Tag::latest()->limit($limit)->get(), 200);
        }

        return $this->paginationResponse(Tag::latest()->paginate(40), 200);
    }
}
