<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AccountLoginRequest;
use App\Http\Requests\Auth\ResetPasswordWithCodeRequest;
use App\Http\Requests\Auth\SendPasswordResetCodeRequest;
use App\Http\Requests\Auth\VerifyPasswordResetCodeRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\AccountLoginService;
use App\Services\Auth\PasswordResetCodeService;
use App\Services\Auth\PasswordResetCodeStatus;
use App\Services\Marketing\PromoterStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function __construct(
        private readonly AccountLoginService $logins,
        private readonly PasswordResetCodeService $resetCodes,
    ) {}

    /**
     * Start Google sign-in.
     *
     * Redirects the browser to Google. Google then calls the callback endpoint.
     *
     * @unauthenticated
     */
    public function redirectToGoogle(): RedirectResponse
    {
        return Socialite::driver('google')->stateless()->redirect();
    }

    /**
     * Finish Google sign-in.
     *
     * Creates the user on first sign-in, then redirects to `{FRONTEND_URL}/auth/callback`
     * with `token` on success or `error=google_login_failed` on failure.
     *
     * @unauthenticated
     */
    public function handleGoogleCallback(): RedirectResponse
    {
        // Every failure (denied consent, expired state, a database error) sends the visitor back
        // to the frontend with one error code instead of an error page from the API.
        try {
            $googleUser = Socialite::driver('google')->stateless()->user();

            $user = User::firstOrCreate(
                ['email' => $googleUser->getEmail()],
                [
                    'name' => $googleUser->getName(),
                    // users.password is required. Nobody knows this one; the user can set
                    // their own later with a reset code.
                    'password' => Str::random(40),
                    'social_id' => $googleUser->getId(),
                    'social_type' => 'google',
                    'image' => $googleUser->getAvatar(),
                ]
            );

            if (! $user->image && $googleUser->getAvatar()) {
                $user->update(['image' => $googleUser->getAvatar()]);
            }

            return $this->redirectToFrontendCallback(['token' => $user->createToken('auth_token')->plainTextToken]);
        } catch (\Throwable) {
            return $this->redirectToFrontendCallback(['error' => 'google_login_failed']);
        }
    }

    /**
     * Sign in.
     *
     * Accepts an email or phone number for either a user or an organization and returns a
     * Sanctum token with the account and its unread counts. `type` says which account signed in.
     *
     * @unauthenticated
     */
    public function login(AccountLoginRequest $request): JsonResponse
    {
        $login = $request->validated('login');

        if (! $this->logins->isValidLogin($login)) {
            return response()->json(['message' => __('account_auth.invalid_login_format')], 422);
        }

        $account = $this->logins->attempt($login, $request->validated('password'));

        if ($account === null) {
            return response()->json(['message' => __('account_auth.invalid_credentials')], 401);
        }

        $token = $this->logins->issueToken($account);
        $type = AccountLoginService::accountType($account);
        $account->makeHidden(['password', 'remember_token']);

        return response()->json([
            'message' => __('account_auth.login_successful', ['type' => ucfirst($type)]),
            'account' => $account,
            ...$this->logins->unreadCounts($account),
            'notifications' => $this->logins->unreadNotifications($account),
            'token' => $token,
            'type' => $type,
            'data' => true,
        ]);
    }

    /**
     * Send a password reset code.
     *
     * Mails a 5-digit code to a registered user. A new request replaces the previous code.
     *
     * @unauthenticated
     */
    public function sendOTP(SendPasswordResetCodeRequest $request): JsonResponse
    {
        $this->resetCodes->send($request->validated('email'));

        return response()->json(['message' => __('account_auth.reset_code_sent')]);
    }

    /**
     * Check a password reset code.
     *
     * Lets the frontend confirm the code before asking for the new password. The code stays valid.
     *
     * @unauthenticated
     */
    public function verifyOTP(VerifyPasswordResetCodeRequest $request): JsonResponse
    {
        $status = $this->resetCodes->status($request->validated('email'), $request->validated('otp'));

        return match ($status) {
            PasswordResetCodeStatus::Invalid => response()->json(['message' => __('account_auth.reset_code_invalid')], 422),
            PasswordResetCodeStatus::Expired => response()->json(['message' => __('account_auth.reset_code_expired')], 422),
            PasswordResetCodeStatus::Valid => response()->json(['message' => __('account_auth.reset_code_verified')]),
        };
    }

    /**
     * Reset the password with a code.
     *
     * Sets the new password and uses up the code. Answers 400 when the code is wrong or expired.
     *
     * @unauthenticated
     */
    public function resetPassword(ResetPasswordWithCodeRequest $request): JsonResponse
    {
        $reset = $this->resetCodes->resetPassword(
            $request->validated('email'),
            $request->validated('otp'),
            $request->validated('password'),
        );

        if (! $reset) {
            return response()->json(['status' => false, 'message' => __('account_auth.reset_code_rejected')], 400);
        }

        return response()->json(['status' => true, 'message' => __('account_auth.password_reset')]);
    }

    /**
     * Sign out.
     *
     * Revokes the token used for this request only; other devices stay signed in.
     */
    public function logout(Request $request): JsonResponse
    {
        $account = $request->user();

        $account->currentAccessToken()->delete();
        $account->is_signed = 0;
        $account->save();

        return response()->json(['message' => __('account_auth.logged_out')]);
    }

    /**
     * Get the signed-in account.
     *
     * Returns the user or organization behind the token with its unread counts. Organizations
     * include their categories, sub-categories, keywords and benefits. For an active promoter
     * the stored promotion totals are recounted first.
     */
    public function getCurrentUser(Request $request, PromoterStatsService $promoterStats): JsonResponse
    {
        $account = $request->user();
        $type = AccountLoginService::accountType($account);

        if ($account instanceof Organization) {
            $account->load(['subCategories', 'categories', 'keywords', 'benefits']);
        }

        $promoter = $account->promoter;
        $isPromoter = $promoter !== null && $promoter->status === 'active';

        if ($isPromoter) {
            $promoterStats->refresh($promoter, $type);
        }

        return response()->json([
            'data' => $account,
            ...$this->logins->unreadCounts($account),
            'type' => $type,
            'is_promoter' => $isPromoter,
        ]);
    }

    /**
     * @param  array<string, string>  $query
     */
    private function redirectToFrontendCallback(array $query): RedirectResponse
    {
        return redirect()->to(config('app.frontend_url').'/auth/callback?'.http_build_query($query));
    }
}
