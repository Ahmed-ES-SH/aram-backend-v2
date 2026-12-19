<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\OrganizationPrivacyPolicy;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class OrganizationPrivacyPolicyController extends Controller
{
    use ApiResponse;

    /**
     * List the privacy policy points for organizations, in English and Arabic.
     *
     * @unauthenticated
     */
    public function index()
    {
        return $this->successResponse(OrganizationPrivacyPolicy::all(), 200);
    }

    /**
     * Add a privacy policy point.
     */
    public function store(Request $request)
    {
        $data = $request->validate([
            'content_en' => 'required|string',
            'content_ar' => 'required|string',
        ]);

        return response()->json(OrganizationPrivacyPolicy::create($data), 201);
    }

    /**
     * Update a privacy policy point. A language that is not sent keeps its text.
     */
    public function update(Request $request, OrganizationPrivacyPolicy $policy)
    {
        $policy->update($request->validate([
            'content_en' => 'sometimes|string',
            'content_ar' => 'sometimes|string',
        ]));

        return response()->json($policy);
    }

    /**
     * Delete a privacy policy point.
     */
    public function destroy(OrganizationPrivacyPolicy $policy)
    {
        $policy->delete();

        return response()->json(['message' => 'Policy deleted successfully']);
    }
}
