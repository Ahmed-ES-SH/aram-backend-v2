<?php

namespace App\Http\Controllers\Marketing;

use App\Http\Controllers\Controller;
use App\Http\Requests\Marketing\CheckCouponRequest;
use App\Http\Requests\Marketing\DistributeCouponRequest;
use App\Http\Requests\Marketing\ListAccountCouponsRequest;
use App\Http\Requests\Marketing\ListActiveCouponsRequest;
use App\Http\Requests\Marketing\ListCouponsRequest;
use App\Http\Requests\Marketing\SendCouponRequest;
use App\Http\Requests\Marketing\StoreCouponRequest;
use App\Http\Requests\Marketing\UpdateCouponRequest;
use App\Models\Coupon;
use App\Services\Marketing\CouponAuthorizationService;
use App\Services\Marketing\CouponFetchService;
use App\Services\Marketing\CouponService;
use App\Services\Marketing\CouponUsageService;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Http\Request;

class CouponController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/coupons';

    public function __construct(
        private CouponFetchService $fetch,
        private CouponService $coupons,
        private CouponAuthorizationService $authorization,
        private CouponUsageService $usage,
        private ImageService $images,
    ) {}

    /**
     * List coupons for the admin screen.
     *
     * Searches the code, title and description, and filters by type, benefit type,
     * status, categories and a date range. Answers 404 with no body when nothing matches.
     */
    public function index(ListCouponsRequest $request)
    {
        $coupons = $this->fetch->paginateForAdmin($request->validated());

        return $coupons->isEmpty() ? $this->noContentResponse() : $this->paginationResponse($coupons, 200);
    }

    /**
     * List the coupons that are active today.
     */
    public function active(ListActiveCouponsRequest $request)
    {
        return $this->successResponse($this->fetch->active($request->validated('query')), 200);
    }

    /**
     * List the active coupons given to an account.
     *
     * Answers 404 with no body when the account has none.
     */
    public function forAccount(ListAccountCouponsRequest $request)
    {
        // Only the account itself or an admin may read an account's coupons.
        if (! AccountAccess::canManage($request->user(), $request->validated('type'), (int) $request->validated('id'))) {
            return $this->errorResponse('You can only view your own coupons.', 403);
        }

        $coupons = $this->fetch->forAccount($request->validated('type'), (int) $request->validated('id'));

        return $coupons->isEmpty() ? $this->noContentResponse() : $this->successResponse($coupons, 200);
    }

    /**
     * Check a coupon code and use it.
     *
     * A valid code is consumed: its usage is recorded, and a free-card coupon issues the card
     * given in card_id.
     */
    public function check(CheckCouponRequest $request)
    {
        $coupon = Coupon::where('code', $request->validated('code'))->first();

        if (! $coupon) {
            return $this->errorResponse('Coupon code is invalid.', 404);
        }

        try {
            $user = $request->user();
            // The organization that passed the coupon on to this user, if any.
            $distributingOrgId = $this->authorization->authorize($user, $coupon);
            $result = $this->usage->apply($user, $coupon, $distributingOrgId, $request->validated());
        } catch (Exception $e) {
            // The coupon services report a refusal as an exception whose code is the HTTP status.
            $status = $e->getCode() >= 100 && $e->getCode() <= 599 ? $e->getCode() : 400;

            return $this->errorResponse($e->getMessage(), $status);
        }

        if ($coupon->benefit_type === 'free_card') {
            return $this->successResponse([], 201, $result['message']);
        }

        return $this->successResponse($coupon, 200, 'Code is valid and applied');
    }

    /**
     * Give a coupon to users and organizations.
     */
    public function send(SendCouponRequest $request)
    {
        $this->coupons->send($request->validated());

        return $this->successResponse([], 200, 'Coupon successfully assigned.');
    }

    /**
     * Pass a coupon from the signed-in organization to a user.
     */
    public function distribute(DistributeCouponRequest $request)
    {
        $organization = $request->user();

        if (AccountAccess::type($organization) !== 'organization') {
            return $this->errorResponse('Only organizations can distribute coupons.', 403);
        }

        if (! $this->coupons->organizationHolds($organization, (int) $request->validated('coupon_id'))) {
            return $this->errorResponse('You do not have this coupon to distribute.', 403);
        }

        $this->coupons->distribute($organization, $request->validated());

        return $this->successResponse([], 200, 'Coupon distributed successfully to the user.');
    }

    /**
     * Create a coupon.
     *
     * Send as multipart/form-data when it has an image. users, organizations and
     * sub_categories may be sent as JSON strings.
     */
    public function store(StoreCouponRequest $request)
    {
        $coupon = $this->coupons->create($request->validated());
        $this->images->ImageUploaderwithvariable($request, $coupon, self::IMAGE_FOLDER, 'image');

        return $this->successResponse($coupon, 201);
    }

    /**
     * Show a coupon with its sub-categories, to an account it was given to or an admin.
     *
     * An admin also gets the accounts it was given to.
     */
    public function show(Request $request, Coupon $coupon)
    {
        $isAdmin = AccountAccess::isAdmin($request->user());

        // The answer holds the code, so an account sees only the coupons it was given.
        if (! $isAdmin && ! $this->coupons->isGivenTo($request->user(), $coupon)) {
            return $this->errorResponse('You can only view your own coupons.', 403);
        }

        $coupon->load(['subCategories', 'category']);

        // The accounts a coupon was given to, with their emails, are for admins only.
        if ($isAdmin) {
            $coupon->load(['users:id,name,image,email', 'organizations:id,title,logo,email']);
        }

        return $this->successResponse($coupon, 200);
    }

    /**
     * Update a coupon.
     *
     * Send as multipart/form-data with _method=PUT when it has a new image.
     */
    public function update(UpdateCouponRequest $request, Coupon $coupon)
    {
        $coupon = $this->coupons->update($coupon, $request->validated());
        $this->images->ImageUploaderwithvariable($request, $coupon, self::IMAGE_FOLDER, 'image');

        return $this->successResponse($coupon, 200);
    }

    /**
     * Delete a coupon and its image.
     */
    public function destroy(Coupon $coupon)
    {
        if ($coupon->image) {
            $this->images->deleteOldImage($coupon, self::IMAGE_FOLDER);
        }

        $this->coupons->delete($coupon);

        return response()->json(['success' => true, 'message' => 'Coupon deleted successfully.'], 200);
    }
}
