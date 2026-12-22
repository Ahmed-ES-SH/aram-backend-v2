<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\CheckUserPasswordRequest;
use App\Http\Requests\Users\ListUserOptionsRequest;
use App\Http\Requests\Users\LookupUsersRequest;
use App\Http\Requests\Users\SearchUsersRequest;
use App\Http\Requests\Users\StoreUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Resources\Users\PublicUserResource;
use App\Models\User;
use App\Services\Marketing\ReferralSignupService;
use App\Services\Media\ImageService;
use App\Support\Auth\AccountAccess;
use App\Support\Auth\IdNumberHash;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class UserController extends Controller
{
    use ApiResponse;

    private const IMAGE_FOLDER = 'images/users';

    public function __construct(private readonly ImageService $images) {}

    /**
     * List users (admin).
     *
     * Newest first, 30 per page. Answers 404 with an empty body when there are no users.
     */
    public function index(): JsonResponse
    {
        $users = User::orderBy('created_at', 'desc')
            ->select('id', 'name', 'image', 'email', 'phone', 'role', 'status', 'gender', 'created_at')
            ->paginate(30);

        if ($users->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($users, 200);
    }

    /**
     * Find users for a center.
     *
     * Organizations and admins only. Searches accounts with the `user` role by name, email or
     * phone (at least 3 characters), 20 per page. A user's email and phone are included only
     * when the query is exactly that email or phone, so the list cannot be used to collect them.
     */
    public function usersForCenter(LookupUsersRequest $request): JsonResponse
    {
        $query = trim($request->validated('query'));

        $users = User::where('role', 'user')
            ->select('id', 'name', 'email', 'image', 'phone')
            ->searchNormalized($query)
            ->paginate(20);

        if ($users->isEmpty()) {
            return $this->noContentResponse();
        }

        $users->getCollection()->each(function (User $user) use ($query) {
            if (strcasecmp((string) $user->email, $query) !== 0 && (string) $user->phone !== $query) {
                $user->makeHidden(['email', 'phone']);
            }
        });

        return $this->paginationResponse($users, 200);
    }

    /**
     * List users for a picker (admin).
     *
     * Id, name, email and image only, 20 per page. With `for_promoters`, only users with the
     * `user` role who are not promoters yet, and an empty page instead of 404.
     */
    public function usersWithSelectedData(ListUserOptionsRequest $request): JsonResponse
    {
        $search = $request->validated('query');

        if ($request->boolean('for_promoters')) {
            $users = User::where('role', 'user')
                ->select('id', 'name', 'email', 'image')
                ->searchNormalized($search)
                ->filterNonPromoters()
                ->paginate(20);

            return $this->paginationResponse($users, 200);
        }

        $users = User::select('id', 'name', 'email', 'image')
            ->searchNormalized($search)
            ->paginate(20);

        if ($users->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($users, 200);
    }

    /**
     * Register a user.
     *
     * Sent as multipart when it includes `image`. A valid `ref_code` credits the promoter
     * who shared it.
     *
     * @unauthenticated
     */
    public function store(StoreUserRequest $request, ReferralSignupService $referrals): JsonResponse
    {
        $data = $request->validated();
        $data['password'] = Hash::make($data['password']);

        if ($request->filled('id_number')) {
            $data['id_number_hash'] = IdNumberHash::of((string) $request->id_number);
            $data['id_number'] = Hash::make($request->id_number);
        }

        $user = User::create($data);

        if ($request->hasFile('image')) {
            $this->images->ImageUploaderwithvariable($request, $user, self::IMAGE_FOLDER, 'image');
        }

        if ($request->filled('ref_code')) {
            $referrals->record($user, $request->ref_code, $request->ip(), $request->device_type);
        }

        return $this->successResponse($this->withDecodedLocation($user), 201);
    }

    /**
     * Get a user.
     *
     * The user themselves and admins get the full profile. Any other signed-in account gets
     * only `id`, `name` and `image`.
     */
    public function show(Request $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! AccountAccess::canManage($request->user(), 'user', $id)) {
            return $this->successResponse(new PublicUserResource($user), 200);
        }

        return $this->successResponse($this->withDecodedLocation($user), 200);
    }

    /**
     * Update a user.
     *
     * The user themselves or an admin. Only an admin may change `role`, `status`,
     * `failed_attempts` and `last_login_at`. Send as multipart with `_method=PUT` to upload `image`.
     *
     * A user changing their own `email` or `password` also sends `current_password`. A new
     * email is unverified until the link sent to it is opened, and the old address is told.
     */
    public function update(UpdateUserRequest $request, int $id): JsonResponse
    {
        $data = $request->validated();
        $user = User::findOrFail($id);

        if ($request->filled('password')) {
            $data['password'] = Hash::make($request->password);
        }

        $user->update($data);

        if ($request->hasFile('image')) {
            $this->images->ImageUploaderwithvariable($request, $user, self::IMAGE_FOLDER, 'image');
        }

        return $this->successResponse($user->fresh(), 200);
    }

    /**
     * Delete a user (admin).
     *
     * Also deletes the user's image.
     */
    public function destroy(int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! empty($user->image)) {
            $this->images->deleteOldImage($user, self::IMAGE_FOLDER);
        }

        $user->delete();

        return $this->successResponse(['name', $user->name], 200);
    }

    /**
     * Search users (admin).
     *
     * Searches all users by name, email or phone, 30 per page.
     */
    public function searchForUsers(SearchUsersRequest $request): JsonResponse
    {
        $users = User::searchNormalized($request->validated('query'))->paginate(30);

        if ($users->total() === 0) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($users, 200);
    }

    /**
     * List all user ids (admin).
     */
    public function getUsersIds(): JsonResponse
    {
        $ids = User::pluck('id')->all();

        if ($ids === []) {
            return $this->noContentResponse();
        }

        return $this->successResponse($ids, 200);
    }

    /**
     * List active user ids (admin).
     *
     * Each item is an object, `{ "id": 1 }`.
     */
    public function getPublicUsersIds(): JsonResponse
    {
        $ids = User::where('status', 'active')
            ->pluck('id')
            ->map(fn (int $id): array => ['id' => $id])
            ->values();

        return $this->successResponse($ids, 200);
    }

    /**
     * Count users (admin).
     */
    public function getUsersCount(): JsonResponse
    {
        return $this->successResponse(User::count(), 200);
    }

    /**
     * Check the user's own password.
     *
     * Answers 200 when it matches and 401 when it does not. Used before sensitive changes.
     */
    public function checkPassword(CheckUserPasswordRequest $request, int $id): JsonResponse
    {
        $user = User::findOrFail($id);

        if (! Hash::check($request->validated('password'), $user->password)) {
            return $this->errorResponse('Password does not match', 401);
        }

        return $this->successResponse(['Message' => 'Password is Correct'], 200, 'Done');
    }

    /**
     * Some clients send `location` as a JSON string, which the `array` cast stores as an
     * encoded string. Decode it so the response always carries an object.
     */
    private function withDecodedLocation(User $user): User
    {
        if (is_string($user->location) && json_validate($user->location)) {
            $user->location = json_decode($user->location, true);
        }

        return $user;
    }
}
