<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\TrackVisitRequest;
use App\Services\Marketing\PromotionService;
use App\Support\Http\ApiResponse;
use App\Support\Http\VisitorAddress;

class PromoterTrackingController extends Controller
{
    use ApiResponse;

    public function __construct(private PromotionService $promotions) {}

    /**
     * Count a visit through a promoter's referral link.
     *
     * Adds one to the promoter's visit total and logs the visit with its referer and device.
     */
    public function __invoke(TrackVisitRequest $request)
    {
        $promoter = $this->promotions->promoterByCode($request->validated('ref_code'));
        $visitor = VisitorAddress::of((string) $request->ip());

        // A repeat visit within two days is answered the same way but not counted again.
        if (! $this->promotions->visitedRecently($promoter, $visitor)) {
            $this->promotions->trackVisit($promoter, $visitor, $request->header('referer'), $request->userAgent());
        }

        return $this->successResponse(['message' => 'Visit tracked'], 200);
    }
}
