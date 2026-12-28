<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\AccountLoginRequest;
use App\Http\Requests\Auth\ExchangeGoogleSignInCodeRequest;
use App\Http\Requests\Auth\ResetPasswordWithCodeRequest;
use App\Http\Requests\Auth\SendPasswordResetCodeRequest;
use App\Http\Requests\Auth\VerifyPasswordResetCodeRequest;
use App\Models\Organization;
use App\Models\User;
use App\Services\Auth\AccountLoginService;
use App\Services\Auth\AccountSessionService;
use App\Services\Auth\GoogleAccountResolver;
use App\Services\Auth\GoogleSignInCodeService;
use App\Services\Auth\GoogleSignInRefused;
use App\Services\Auth\PasswordResetCodeService;
use App\Services\Auth\PasswordResetCodeStatus;
use App\Services\Marketing\PromoterStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;

class AuthController extends Controller
{
    public function __construct(
        private readonly AccountLoginService $logins,
        private readonly AccountSessionService $sessions,
        private readonly PasswordResetCodeService $resetCodes,
    ) {}

    /**
     * The `state` a frontend may send: a random value it keeps until the callback.
     */
    private const GOOGLE_STATE_PATTERN = '/^[A-Za-z0-9_-]{16,128}$/';

    /**
     * Start Google sign-in.
     *
     * Redirects the browser to Google. Google then calls the callback endpoint. The frontend
     * should send a random `state` (16 to 128 letters, digits, `-` or `_`) that it keeps; the
     * callback hands it back, so the frontend can refuse a sign-in it did not start. Answers
     * 422 for a `state` in another format.
     *
     * @unauthenticated
     */
    public function redirectToGoogle(Request $request): RedirectResponse
    {
        $state = $request->validate([
            'state' => ['nullable', 'string', 'regex:'.self::GOOGLE_STATE_PATTERN],
        ])['state'] ?? null;

        $google = Socialite::driver('google')->stateless();

        return ($state === null ? $google : $google->with(['state' => $state]))->redirect();
    }

    /**
     * Finish Google sign-in.
     *
     * Creates the user on first sign-in, then redirects to `{FRONTEND_URL}/auth/callback`
     * with a one-time `code` on success, or with `error` on failure, and with the `state` the
     * frontend sent to the redirect:
     *
     * - `google_email_unverified`: Google has not verified this email.
     * - `account_email_unverified`: an account with this email exists but has not verified it;
     *   the person signs in with their password and verifies their email first.
     * - `organization_email`: the email belongs to an organization, which signs in with its password.
     * - `linked_to_other_google_account`: the account is already linked to another Google account.
     * - `google_login_failed`: anything else, such as denied consent.
     *
     * The frontend trades the code for a token at `POST /api/auth/google/exchange`.
     *
     * @unauthenticated
     */
    public function handleGoogleCallback(Request $request, GoogleSignInCodeService $codes, GoogleAccountResolver $accounts): RedirectResponse
    {
        // The frontend's own state, handed back so it can check the sign-in is the one it began.
        $state = preg_match(self::GOOGLE_STATE_PATTERN, (string) $request->query('state')) === 1
            ? ['state' => $request->query('state')]
            : [];

        // Every failure (denied consent, expired state, a database error) sends the visitor back
        // to the frontend with an error code instead of an error page from the API.
        try {
            $user = $accounts->resolve(Socialite::driver('google')->stateless()->user());

            return $this->redirectToFrontendCallback(['code' => $codes->issue($user)] + $state);
        } catch (GoogleSignInRefused $refused) {
            return $this->redirectToFrontendCallback(['error' => $refused->getMessage()] + $state);
        } catch (\Throwable) {
            return $this->redirectToFrontendCallback(['error' => 'google_login_failed'] + $state);
        }
    }

    /**
     * Finish Google sign-in with the one-time code.
     *
     * Trades the `code` from the Google redirect for a token for this device. Answers 422 when
     * the code is wrong, expired or already used, and 403 when the account is banned or inactive.
     *
     * @unauthenticated
     */
    public function exchangeGoogleCode(ExchangeGoogleSignInCodeRequest $request, GoogleSignInCodeService $codes): JsonResponse
    {
        $user = $codes->redeem($request->validated('code'));

        if ($user === null) {
            return response()->json(['message' => __('account_auth.google_code_invalid')], 422);
        }

        if ($this->logins->isDisabled($user)) {
            return response()->json(['message' => __('account_auth.account_disabled')], 403);
        }

        return response()->json($this->signIn($user, $request, $request->validated('device_name')));
    }

    /**
     * Sign in.
     *
     * Accepts an email or phone number for either a user or an organization and returns a
     * Sanctum token for this device with the account and its unread counts. `type` says which
     * account signed in. Signing in on more than the allowed number of devices signs out the
     * least recently used one. Banned and inactive users get 403.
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

        if ($this->logins->isDisabled($account)) {
            return response()->json(['message' => __('account_auth.account_disabled')], 403);
        }

        return response()->json($this->signIn($account, $request, $request->validated('device_name')));
    }

    /**
     * Send a password reset code.
     *
     * Mails a 6-digit code to a registered user or organization. A new request replaces the previous code. The answer
     * is the same whether or not the email is registered, so it cannot be used to find accounts.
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
     * Sets the new password, signs the account out on every device and uses up the code. Answers 400 when the code is wrong or expired.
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
        $account->refreshSignedInFlag();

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
     * Starts a session for this device and builds the sign-in response.
     *
     * @return array<string, mixed>
     */
    private function signIn(User|Organization $account, Request $request, ?string $deviceName): array
    {
        $token = $this->sessions->start($account, $request, $deviceName);
        $this->logins->recordSignIn($account);
        $type = AccountLoginService::accountType($account);
        $account->makeHidden(['password', 'remember_token']);

        return [
            'message' => __('account_auth.login_successful', ['type' => ucfirst($type)]),
            'account' => $account,
            ...$this->logins->unreadCounts($account),
            'notifications' => $this->logins->unreadNotifications($account),
            'token' => $token,
            'type' => $type,
            'data' => true,
        ];
    }

    /**
     * @param  array<string, string>  $query
     */
    private function redirectToFrontendCallback(array $query): RedirectResponse
    {
        return redirect()->to(config('app.frontend_url').'/auth/callback?'.http_build_query($query));
    }
}
