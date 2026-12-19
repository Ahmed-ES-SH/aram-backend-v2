<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\PrivacyPolicy;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class PrivacyPolicyController extends Controller
{
    use ApiResponse;

    /**
     * List the user privacy policy points.
     *
     * @unauthenticated
     */
    public function index()
    {
        $points = PrivacyPolicy::all();

        return $this->successResponse($points, 200);
    }

    // إضافة نقطة جديدة

    /**
     * Add a user privacy policy point.
     *
     * Admin only.
     */
    public function store(Request $request)
    {
        $request->validate([
            'content_en' => 'required|string',
            'content_ar' => 'required|string',
        ]);

        $policy = PrivacyPolicy::create([
            'content_en' => $request->content_en,
            'content_ar' => $request->content_ar,
        ]);

        $policy->save();

        return response()->json($policy, 201);
    }

    // تعديل نقطة

    /**
     * Update a user privacy policy point.
     *
     * Admin only. Only the languages sent change.
     */
    public function update(Request $request, $id)
    {
        $request->validate([
            'content_en' => 'sometimes|string',
            'content_ar' => 'sometimes|string',
        ]);

        $policy = PrivacyPolicy::findOrFail($id);
        $policy->update($request->only(['content_en', 'content_ar']));

        $policy->save();

        return response()->json($policy);
    }

    // حذف نقطة

    /**
     * Delete a user privacy policy point.
     *
     * Admin only.
     */
    public function destroy($id)
    {
        $policy = PrivacyPolicy::findOrFail($id);
        $policy->delete();

        return response()->json(['message' => 'Policy deleted successfully']);
    }
}
