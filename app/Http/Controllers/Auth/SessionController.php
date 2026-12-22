<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Resources\Auth\SessionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * The devices the signed-in account is signed in on. Each device is one Sanctum token.
 */
class SessionController extends Controller
{
    /**
     * List my signed-in devices.
     *
     * Most recently used first. `is_current` marks the device making this request.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $sessions = $request->user()->tokens()->mostRecentlyUsedFirst()->get();

        return SessionResource::collection($sessions);
    }

    /**
     * Sign out one device.
     *
     * Answers 404 for a device that is not mine. Signing out the current device works like logout.
     */
    public function destroy(Request $request, int $session): JsonResponse
    {
        $account = $request->user();

        $account->tokens()->whereKey($session)->firstOrFail()->delete();
        $account->refreshSignedInFlag();

        return response()->json(['message' => __('account_auth.session_ended')]);
    }

    /**
     * Sign out every other device.
     *
     * The device making this request stays signed in.
     */
    public function destroyOthers(Request $request): JsonResponse
    {
        $account = $request->user();

        $account->signOutOtherDevices($account->currentAccessToken()->getKey());

        return response()->json(['message' => __('account_auth.other_sessions_ended')]);
    }
}
