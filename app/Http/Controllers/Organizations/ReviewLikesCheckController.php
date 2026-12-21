<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\ReviewLikesCheck;
use App\Support\Auth\AccountAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ReviewLikesCheckController extends Controller
{
    /**
     * Like a review as the signed-in user.
     *
     * Only user accounts can like reviews, once each.
     */
    public function store(Request $request, OrganizationReview $review)
    {
        return $this->like($request, $review);
    }

    /**
     * Deprecated shape of store(): the review comes in the body.
     */
    public function storeLegacy(Request $request)
    {
        $request->validate([
            'organization_id' => 'required|exists:organizations,id',
            'review_id' => 'required|exists:organization_reviews,id',
        ]);

        return $this->like($request, OrganizationReview::findOrFail($request->review_id));
    }

    /**
     * List the ids of an organization's reviews that a user liked.
     *
     * Only the signed-in user's own likes are listed; for anyone else the list is empty.
     *
     * @unauthenticated
     */
    public function likedByUser(Organization $organization, int $userId)
    {
        $viewer = auth('sanctum')->user();
        if (! $viewer || ! AccountAccess::owns($viewer, 'user', $userId)) {
            return response()->json(['data' => []], 200);
        }

        $reviewIds = ReviewLikesCheck::where('organization_id', $organization->id)
            ->where('user_id', $userId)
            ->pluck('review_id');

        return response()->json(['data' => $reviewIds], 200);
    }

    /**
     * Remove the signed-in user's like from a review.
     *
     * Only user accounts can call it.
     */
    public function destroy(Request $request, OrganizationReview $review)
    {
        return $this->unlike($review, $request->user()->id);
    }

    /**
     * Deprecated shape of destroy(): the user comes in the address and must be the caller.
     */
    public function destroyLegacy(Request $request, int $reviewId, int $userId)
    {
        if (! AccountAccess::owns($request->user(), 'user', $userId)) {
            return response()->json(['message' => 'You can only remove your own reaction.'], 403);
        }

        return $this->unlike(OrganizationReview::findOrFail($reviewId), $userId);
    }

    private function like(Request $request, OrganizationReview $review)
    {
        $user = $request->user();

        if (AccountAccess::type($user) !== 'user') {
            return response()->json(['message' => 'Only user accounts can react to reviews.'], 403);
        }

        try {
            // The unique key on (user_id, review_id) stops a second like sent at the same moment.
            $like = DB::transaction(function () use ($user, $review) {
                // The organization comes from the review, so a like is always stored under the right one.
                $like = new ReviewLikesCheck;
                $like->user_id = $user->id;
                $like->review_id = $review->id;
                $like->organization_id = $review->organization_id;
                $like->save();
                $review->increment('like_counts');

                return $like;
            });
        } catch (UniqueConstraintViolationException) {
            return response()->json(['message' => 'User has already reacted to this review.']);
        }

        return response()->json(['data' => $like, 'message' => 'User reacted successfully.'], 201);
    }

    private function unlike(OrganizationReview $review, int $userId)
    {
        $removed = DB::transaction(function () use ($review, $userId) {
            $deleted = ReviewLikesCheck::where('review_id', $review->id)->where('user_id', $userId)->delete();

            if ($deleted) {
                OrganizationReview::whereKey($review->id)->where('like_counts', '>', 0)->decrement('like_counts');
            }

            return $deleted > 0;
        });

        if (! $removed) {
            return response()->json(['message' => 'No reaction found to remove.'], 404);
        }

        return response()->json(['message' => 'User successfully removed their reaction.']);
    }
}
