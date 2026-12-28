<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\ListActivitiesByTypeRequest;
use App\Http\Requests\Marketing\ListPromoterActivitiesRequest;
use App\Http\Requests\Marketing\StorePromoterActivity;
use App\Http\Requests\Marketing\TopReferredBuyersRequest;
use App\Http\Resources\Marketing\OwnPromotionActivityResource;
use App\Models\Promoter;
use App\Services\Marketing\PromoterReportService;
use App\Services\Marketing\PromotionService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use App\Support\Http\VisitorAddress;
use Illuminate\Http\Request;

class PromotionActivityController extends Controller
{
    use ApiResponse;

    public function __construct(
        private PromoterReportService $reports,
        private PromotionService $promotions,
    ) {}

    /**
     * List the signed-in account's own promoter activities, newest first.
     *
     * Leaves out who the visitor or buyer was and what they sent.
     */
    public function mine(Request $request)
    {
        $account = $request->user();
        $type = AccountAccess::type($account);

        if (! $this->reports->promoterOf($type, $account->id)) {
            return $this->errorResponse('Promoter profile not found.', 404);
        }

        $activities = $this->reports->activities($type, $account->id);

        return $this->paginationResponse($activities->through(fn ($activity) => new OwnPromotionActivityResource($activity)), 200);
    }

    /**
     * List one promoter's activities for the admin screen.
     *
     * Each signup carries the member who signed up.
     */
    public function forPromoter(ListPromoterActivitiesRequest $request)
    {
        $type = $request->validated('account_type');
        $accountId = (int) $request->validated('account_id');

        if (! $this->reports->promoterOf($type, $accountId)) {
            return $this->errorResponse('Promoter profile not found.', 404);
        }

        $page = $request->validated('page') ? (int) $request->validated('page') : null;

        return $this->paginationResponse($this->reports->activitiesWithSignups($type, $accountId, $page), 200);
    }

    /**
     * List one promoter's activities of one type, each with the member it is about.
     *
     * Answers 404 with no body when there are none.
     */
    public function byType(ListActivitiesByTypeRequest $request)
    {
        $activities = $this->reports->activitiesOfType(
            $request->validated('promoter_type'),
            (int) $request->validated('promoter_id'),
            $request->validated('activity_type'),
        );

        return $activities->total() === 0 ? $this->noContentResponse() : $this->paginationResponse($activities, 200);
    }

    /**
     * Show the five promoters with the highest purchase commissions.
     */
    public function topPromoters()
    {
        return $this->successResponse([
            'data' => $this->reports->topPromoters(),
            'total' => Promoter::count(),
        ], 200);
    }

    /**
     * Show the five members whose purchases earned one promoter the most commission.
     */
    public function topBuyers(TopReferredBuyersRequest $request)
    {
        $buyers = $this->reports->topReferredBuyers($request->validated('promoter_type'), (int) $request->validated('promoter_id'));

        return $this->successResponse($buyers, 200);
    }

    /**
     * Log a visit reported by a referral link.
     *
     * Public. A visit from the same IP address within two days is refused.
     *
     * @unauthenticated
     */
    public function store(StorePromoterActivity $request)
    {
        $promoter = $this->promotions->promoterByCode($request->validated('ref_code'));

        if (! $promoter) {
            return $this->errorResponse('Promoter not found', 404);
        }

        if ($promoter->status === 'disabled') {
            return $this->errorResponse('Promoter is disabled', 403);
        }

        $ip = VisitorAddress::of((string) $request->getClientIp());

        if ($this->promotions->visitedRecently($promoter, $ip)) {
            return $this->errorResponse('IP already exists', 403);
        }

        return $this->successResponse($this->promotions->recordVisit($promoter, $request->validated(), $ip), 201);
    }
}
