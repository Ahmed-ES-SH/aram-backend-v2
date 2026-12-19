<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\OrganizationTermsCondition;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class OrganizationTermsConditionController extends Controller
{
    use ApiResponse;

    /**
     * List the terms organizations agree to, one point each, in English and Arabic.
     *
     * @unauthenticated
     */
    public function index()
    {
        return $this->successResponse(OrganizationTermsCondition::all(), 200);
    }

    /**
     * Add a terms point.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'content_en' => 'required|string',
            'content_ar' => 'required|string',
        ]);

        return $this->successResponse(OrganizationTermsCondition::create($data), 201);
    }

    /**
     * Update a terms point. A language that is not sent keeps its text.
     */
    public function update(Request $request, OrganizationTermsCondition $term)
    {
        $term->update($request->validate([
            'content_en' => 'sometimes|string',
            'content_ar' => 'sometimes|string',
        ]));

        return $this->successResponse($term, 200);
    }

    /**
     * Delete a terms point.
     */
    public function destroy(OrganizationTermsCondition $term)
    {
        $term->delete();

        return $this->successResponse('Terms point deleted successfully.', 200);
    }
}
