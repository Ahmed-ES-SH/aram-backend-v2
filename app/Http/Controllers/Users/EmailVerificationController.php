<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\SendEmailVerificationRequest;
use App\Mail\VerifyEmail;
use App\Models\Organization;
use App\Models\PromotionActivity;
use App\Models\User;
use App\Services\Auth\EmailVerificationTokenService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

/**
 * Email verification for users and organizations. The link in the mail points to
 * verify(), which marks the email as verified and sends the browser to the login page.
 */
class EmailVerificationController extends Controller
{
    use ApiResponse;

    /**
     * Send the verification email.
     *
     * Looks the email up among users first, then organizations, and mails a new link.
     *
     * @unauthenticated
     */
    public function send(SendEmailVerificationRequest $request, EmailVerificationTokenService $tokens): JsonResponse
    {
        $email = $request->validated('email');
        $account = User::where('email', $email)->first() ?? Organization::where('email', $email)->first();

        if ($account === null) {
            return $this->notFoundResponse('User Not Found With This Email');
        }

        if ($account->email_verified_at) {
            return response()->json(['message' => 'تم تفعيل الحساب مسبقًا.'], 400);
        }

        Mail::to($account->email)->send(new VerifyEmail($account, $tokens->issue($account)));

        return response()->json(['message' => 'Email Send Successfully'], 200);
    }

    /**
     * Verify an email from the link.
     *
     * Opened from the email, with `token` and `account_type` (`user` or `organization`) in the
     * query string. A link works for 48 hours. On success the browser is redirected to
     * `{FRONTEND_URL}/login`. When the link fails, a browser is redirected to
     * `{FRONTEND_URL}/login?verification=` with `not_found`, `already_verified` or `invalid`, and
     * a request that asks for JSON gets 404 or 400.
     *
     * @unauthenticated
     */
    public function verify(Request $request, int $id, EmailVerificationTokenService $tokens): JsonResponse|RedirectResponse
    {
        $accountType = $request->query('account_type');
        $account = $accountType === 'user' ? User::find($id) : Organization::find($id);

        if ($account === null) {
            return $this->refuse($request, 'not_found', 'الحساب غير موجود.', 404);
        }

        if ($account->email_verified_at) {
            return $this->refuse($request, 'already_verified', 'تم تفعيل الحساب مسبقًا.', 400);
        }

        if (! $tokens->matches($account, (string) $request->query('token'))) {
            return $this->refuse($request, 'invalid', 'رمز التحقق غير صالح.', 400);
        }

        // A referred signup only counts for the promoter once the new member verifies.
        PromotionActivity::where('member_id', $id)
            ->where('member_type', AccountAccess::type($account))
            ->first()
            ?->update(['is_active' => '1']);

        $tokens->markVerified($account);

        return redirect(config('app.frontend_url').'/login');
    }

    /**
     * The link is opened in a browser on the API's domain, so a browser goes back to the
     * frontend's login page with `?verification=` saying why. An API client gets JSON.
     */
    private function refuse(Request $request, string $reason, string $message, int $status): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['message' => $message], $status);
        }

        return redirect(config('app.frontend_url').'/login?verification='.$reason);
    }
}
