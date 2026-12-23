<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationReview;
use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;

class OrganizationReviewController extends Controller
{
    use ApiResponse;

    /**
     * List an organization's reviews with their authors, newest first, 10 a page.
     *
     * Answers 404 when there are none.
     *
     * @unauthenticated
     */
    public function forOrganization(Organization $organization)
    {
        $reviews = OrganizationReview::where('organization_id', $organization->id)
            ->orderBy('created_at', 'desc')
            ->with('user:id,name,image')
            ->paginate(10);

        if ($reviews->isEmpty()) {
            return response()->json(['message' => 'No reviews Founded For THis Organization'], 404);
        }

        return response()->json([
            'data' => $reviews->items(),
            'pagination' => [
                'current_page' => $reviews->currentPage(),
                'last_page' => $reviews->lastPage(),
                'total' => $reviews->total(),
                'per_page' => $reviews->perPage(),
            ],
        ], 200);
    }

    /**
     * Summarize an organization's reviews: the total, the average and the count and share of each star.
     *
     * @unauthenticated
     */
    public function summary(Organization $organization)
    {
        $countsByStars = OrganizationReview::where('organization_id', $organization->id)
            ->selectRaw('stars, COUNT(*) as count')
            ->groupBy('stars')
            ->pluck('count', 'stars');

        $totalReviews = $countsByStars->sum();
        $totalStars = 0;
        $starsSummary = [];

        for ($stars = 1; $stars <= 5; $stars++) {
            $count = (int) ($countsByStars[$stars] ?? 0);
            $starsSummary[$stars] = [
                'count' => $count,
                'percentage' => $totalReviews > 0 ? round(($count / $totalReviews) * 100, 2) : 0,
            ];
            $totalStars += $count * $stars;
        }

        return response()->json([
            'organization_id' => $organization->id,
            'total_reviews' => $totalReviews,
            'average_rating' => $totalReviews > 0 ? round($totalStars / $totalReviews, 2) : 0,
            'reviews_count_by_stars' => $starsSummary,
        ]);
    }

    /**
     * Review an organization as the signed-in user.
     */
    public function store(StoreOrganizationReview $request)
    {
        $data = $request->validated();

        // One review per user and organization: posting again updates the first one.
        $review = OrganizationReview::updateOrCreate(
            ['user_id' => $request->user()->id, 'organization_id' => $data['organization_id']],
            Arr::except($data, 'organization_id'),
        );

        return $this->successResponse($review->load('user'), $review->wasRecentlyCreated ? 201 : 200);
    }

    /**
     * Delete a review.
     *
     * Its author or an admin may delete it.
     */
    public function destroy(Request $request, OrganizationReview $review)
    {
        if (! AccountAccess::canManage($request->user(), 'user', $review->user_id)) {
            return $this->errorResponse('You are not allowed to do this.', 403);
        }

        $review->delete();

        return $this->successResponse('Review deleted successfully.', 200);
    }
}
