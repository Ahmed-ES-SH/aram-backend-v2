<?php

namespace App\Http\Controllers\Organizations;

use App\Http\Controllers\Controller;
use App\Http\Requests\Organizations\StoreOrganizationRequest;
use App\Http\Requests\Organizations\StoreOrganizationWithOfferRequest;
use App\Http\Requests\Organizations\UpdateOrganizationRequest;
use App\Models\Organization;
use App\Services\Organizations\CreateOrganizationService;
use App\Services\Organizations\DeleteOrganizationService;
use App\Services\Organizations\FetchOrganizationsData;
use App\Services\Organizations\UpdateOrganizationService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class OrganizationController extends Controller
{
    use ApiResponse;

    /**
     * Sign-in activity and internal columns that only the organization itself and admins see.
     */
    private const PRIVATE_PROFILE_FIELDS = [
        'failed_attempts', 'last_login_at', 'last_seen_at', 'is_signed',
        'email_verified', 'email_verified_at', 'email_verification_expires_at',
        'user_id', 'coupon_id', 'usage_limit', 'current_usage', 'account_type',
    ];

    public function __construct(
        private CreateOrganizationService $creator,
        private UpdateOrganizationService $updater,
        private FetchOrganizationsData $fetcher,
        private DeleteOrganizationService $deleter,
    ) {}

    /**
     * List published organizations, 12 a page.
     *
     * Filters: query (text search), rating and number_of_reservations (minimums), categories and
     * sub_categories (comma-separated ids), time (open at that time), open_time with close_time (open
     * within that range). Answers 404 with no body when nothing matches.
     *
     * @unauthenticated
     */
    public function publicIndex(Request $request)
    {
        return $this->fetcher->publishedOrganizations($request);
    }

    /**
     * List the ten best-rated published organizations.
     *
     * @unauthenticated
     */
    public function top()
    {
        return $this->fetcher->TopTenPublicOrganizations();
    }

    /**
     * List published, active organizations in their display order.
     *
     * limit sets how many, 12 by default and at most 100.
     *
     * @unauthenticated
     */
    public function active(Request $request)
    {
        $request->validate(['limit' => 'nullable|integer|min:1|max:100']);

        return $this->fetcher->activeOrganizations($request);
    }

    /**
     * List published organizations with a few fields each, 20 a page, for pickers.
     *
     * query searches by name. Answers 404 with no body when nothing matches.
     *
     * @unauthenticated
     */
    public function publicOptions(Request $request)
    {
        return $this->fetcher->publishedOrganizationswithSelectedData($request);
    }

    /**
     * List the ids of all published organizations.
     *
     * @unauthenticated
     */
    public function publicIds()
    {
        return $this->fetcher->getPublicOrganizationsIds();
    }

    /**
     * Count all organizations.
     *
     * @unauthenticated
     */
    public function count()
    {
        return $this->successResponse(Organization::count(), 200);
    }

    /**
     * List the ids of organizations that have no working hours set.
     *
     * @unauthenticated
     */
    public function withoutWorkingHours()
    {
        $ids = Organization::whereNull('open_at')->whereNull('close_at')->pluck('id')->all();

        return $this->successResponse($ids, 200);
    }

    /**
     * List the map location of every published organization.
     *
     * category_id keeps only the organizations in that category.
     *
     * @unauthenticated
     */
    public function locations(Request $request)
    {
        return $this->fetcher->getLocations($request);
    }

    /**
     * Show one organization with its categories, sub-categories, keywords and benefits.
     *
     * `category` holds its first category. An organization that is not published answers 404,
     * except to the organization itself and to admins.
     *
     * @unauthenticated
     */
    public function show(Organization $organization)
    {
        $viewer = auth('sanctum')->user();
        $managesIt = $viewer && AccountAccess::canManage($viewer, 'organization', $organization->id);

        if ($organization->status !== 'published' && ! $managesIt) {
            return $this->errorResponse('Organization not found.', 404);
        }

        $organization->load(['subCategories', 'categories', 'keywords', 'benefits']);
        $organization->setAttribute('category', $organization->categories->first());

        if (! $managesIt) {
            $organization->makeHidden(self::PRIVATE_PROFILE_FIELDS);
        }

        return $this->successResponse($organization, 200);
    }

    /**
     * List an organization's categories.
     *
     * @unauthenticated
     */
    public function categories(Organization $organization)
    {
        return $this->successResponse($organization->categories()->get(['categories.id', 'title_en', 'title_ar', 'icon_name']), 200);
    }

    /**
     * Show an organization's working hours and booking price.
     *
     * @unauthenticated
     */
    public function workingHours(Organization $organization)
    {
        return $this->successResponse($organization->only('open_at', 'close_at', 'confirmation_price', 'confirmation_status'), 200);
    }

    /**
     * Sign up a new organization together with its first offer.
     *
     * @unauthenticated
     */
    public function signUp(StoreOrganizationWithOfferRequest $request)
    {
        try {
            $created = $this->creator->storeOrganizationWithOffer($request);

            return $this->successResponse([
                'organization' => $created['organization'],
                'offer' => $created['offer'],
            ], 201);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * Check that an email is free for a new organization.
     *
     * Answers 422 when a user or an organization already uses it.
     *
     * @unauthenticated
     */
    public function checkEmail(Request $request)
    {
        $request->validate([
            'email' => 'required|email|unique:organizations,email|unique:users,email',
        ]);

        return $this->successResponse([], 200);
    }

    /**
     * Update an organization.
     *
     * Send as multipart/form-data with _method=PUT when it carries files. The organization itself or an
     * admin may update it; only an admin may change its status, rating and other admin fields.
     *
     * An organization changing its own `email` or `password` also sends `current_password`. A new
     * email is unverified until the link sent to it is opened, and the old address is told.
     */
    public function update(UpdateOrganizationRequest $request, Organization $organization)
    {
        return $this->successResponse($this->updater->updateOrganization($request, $organization->id), 200);
    }

    /**
     * Check the signed-in organization's password.
     *
     * Answers 401 when it does not match.
     */
    public function checkPassword(Request $request, Organization $organization)
    {
        if (! AccountAccess::owns($request->user(), 'organization', $organization->id)) {
            return $this->errorResponse('You are not allowed to do this.', 403);
        }

        $request->validate(['password' => 'required|string']);

        if (! Hash::check($request->password, $organization->password)) {
            return $this->errorResponse('Incorrect Password', 401);
        }

        return $this->successResponse(['Message' => 'Password is Correct'], 200);
    }

    /**
     * Delete an organization with its images.
     *
     * The organization itself or an admin may delete it.
     */
    public function destroy(Request $request, Organization $organization)
    {
        if (! AccountAccess::canManage($request->user(), 'organization', $organization->id)) {
            return $this->errorResponse('You are not allowed to do this.', 403);
        }

        return $this->deleter->destroy($organization->id);
    }

    /**
     * List all organizations with their relations, 12 a page, for the admin screen.
     *
     * Filters: query, status, rating, number_of_reservations, active and categories (comma-separated ids).
     * Answers 404 with no body when nothing matches.
     */
    public function index(Request $request)
    {
        return $this->fetcher->index($request);
    }

    /**
     * Create an organization from the admin screen.
     */
    public function store(StoreOrganizationRequest $request)
    {
        try {
            return $this->successResponse($this->creator->store($request), 201);
        } catch (Exception $e) {
            return $this->errorResponse($e->getMessage(), 500);
        }
    }

    /**
     * List organizations for the admin table, 25 a page, newest first.
     *
     * query searches by name.
     */
    public function table(Request $request)
    {
        $request->validate(['query' => 'nullable|string|max:255']);

        return $this->fetcher->OrganizationsForSelectionTable($request->input('query'));
    }

    /**
     * List the ids of all organizations.
     */
    public function ids()
    {
        return $this->successResponse(Organization::pluck('id'), 200);
    }

    /**
     * List published organizations with their name and logo, for admin pickers.
     *
     * Without query it returns them all; with query it searches by name, 20 a page.
     */
    public function options(Request $request)
    {
        return $this->fetcher->organizationWithSelectedData($request);
    }
}
