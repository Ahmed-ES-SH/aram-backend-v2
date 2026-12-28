<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\CheckPromoterCodeRequest;
use App\Http\Requests\Marketing\SearchPromotersRequest;
use App\Http\Requests\Marketing\ShowPromoterRequest;
use App\Http\Requests\Marketing\StorePromoterRequest;
use App\Http\Requests\Marketing\UpdatePromoterRequest;
use App\Http\Resources\Marketing\OwnPromotionActivityResource;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\User;
use App\Services\Marketing\PromoterReportService;
use App\Services\Marketing\PromotionService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;

class PromoterController extends Controller
{
    use ApiResponse;

    public function __construct(
        private PromoterReportService $reports,
        private PromotionService $promotions,
    ) {}

    /**
     * List all promoters, users and organizations, except those whose account was deleted.
     *
     * Answers 404 with no body when there are none.
     */
    public function index()
    {
        $promoters = Promoter::whereHasMorph('promoter', [User::class, Organization::class])
            ->withAccount()
            ->paginate(15);

        return $promoters->total() === 0 ? $this->noContentResponse() : $this->paginationResponse($promoters, 200);
    }

    /**
     * Search promoters by name, email, phone or referral code.
     *
     * Arabic letter variants match each other. Answers 404 with no body when nothing matches.
     */
    public function search(SearchPromotersRequest $request)
    {
        $promoters = Promoter::withAccount()
            ->searchInPromoterData($request->validated('query'))
            ->paginate(15);

        return $promoters->total() === 0 ? $this->noContentResponse() : $this->paginationResponse($promoters, 200);
    }

    /**
     * Give a user or an organization a promoter profile.
     *
     * Answers 409 when the account already has one. A user and an organization with the
     * same id may each have one.
     */
    public function store(StorePromoterRequest $request)
    {
        $data = $request->validated();
        $modelClass = $data['promoter_type'] === 'user' ? User::class : Organization::class;
        $modelClass::findOrFail($data['promoter_id']);

        if (Promoter::where('promoter_type', $data['promoter_type'])->where('promoter_id', $data['promoter_id'])->exists()) {
            return response()->json(['message' => 'This account already has a promoter profile.'], 409);
        }

        $promoter = Promoter::create($data);

        return $this->successResponse(['message' => 'Promoter added successfully.', 'data' => $promoter], 201);
    }

    /**
     * Show an account's promoter profile, optionally with a page of its activities.
     *
     * The account itself or an admin may read it. Only an admin gets the full activity records.
     */
    public function show(ShowPromoterRequest $request, int $accountId)
    {
        $type = $request->validated('type');

        if (! AccountAccess::canManage($request->user(), $type, $accountId)) {
            return $this->errorResponse('You can only view your own promoter profile.', 403);
        }

        $promoter = Promoter::withAccount()
            ->where('promoter_id', $accountId)
            ->where('promoter_type', $type)
            ->firstOrFail();

        if (! $request->validated('activities')) {
            return $this->successResponse(['promoter' => $promoter], 200);
        }

        $page = $promoter->activities()->paginate(10);

        if (! AccountAccess::isAdmin($request->user())) {
            $page->through(fn ($activity) => new OwnPromotionActivityResource($activity));
        }

        return $this->successResponse([
            'promoter' => $promoter,
            'activities' => [
                'data' => $page->items(),
                'last_page' => $page->lastPage(),
                'total' => $page->total(),
                'per_page' => $page->perPage(),
            ],
        ], 200);
    }

    /**
     * Change a promoter's status, discount or referral code.
     */
    public function update(UpdatePromoterRequest $request, Promoter $promoter)
    {
        $promoter->update($request->validated());

        return $this->successResponse(['message' => 'Promoter updated successfully.', 'data' => $promoter], 200);
    }

    /**
     * Delete a promoter profile and its activities.
     */
    public function destroy(Promoter $promoter)
    {
        $promoter->delete();

        return $this->successResponse('Promoter deleted successfully.', 200);
    }

    /**
     * Check that a referral code belongs to an active promoter, and show the discount it gives.
     */
    public function checkCode(CheckPromoterCodeRequest $request)
    {
        $promoter = $this->promotions->promoterByCode($request->validated('ref_code'));

        if ($promoter->status === 'disabled') {
            return $this->errorResponse('Promoter is disabled.', 403);
        }

        // Any account may ask, so the promoter's identity and totals stay out of the answer.
        return $this->successResponse($promoter->only(['referral_code', 'discount_percentage']), 200);
    }
}
