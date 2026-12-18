<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\SendEmailVerificationRequest;
use App\Mail\VerifyEmail;
use App\Models\Organization;
use App\Models\PromotionActivity;
use App\Models\User;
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
    public function send(SendEmailVerificationRequest $request): JsonResponse
    {
        $email = $request->validated('email');
        $account = User::where('email', $email)->first() ?? Organization::where('email', $email)->first();

        if ($account === null) {
            return $this->notFoundResponse('User Not Found With This Email');
        }

        if ($account->email_verified_at) {
            return response()->json(['message' => 'تم تفعيل الحساب مسبقًا.'], 400);
        }

        $account->email_verification_token = sha1(time());
        $account->save();

        Mail::to($account->email)->send(new VerifyEmail($account));

        return response()->json(['message' => 'Email Send Successfully'], 200);
    }

    /**
     * Verify an email from the link.
     *
     * Opened from the email, with `token` and `account_type` (`user` or `organization`) in the
     * query string. On success the browser is redirected to `{FRONTEND_URL}/login`.
     *
     * @unauthenticated
     */
    public function verify(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $accountType = $request->query('account_type');
        $account = $accountType === 'user' ? User::find($id) : Organization::find($id);

        if ($account === null) {
            return response()->json(['message' => 'الحساب غير موجود.'], 404);
        }

        if ($account->email_verified_at) {
            return response()->json(['message' => 'تم تفعيل الحساب مسبقًا.'], 400);
        }

        if ($account->email_verification_token !== $request->query('token')) {
            return response()->json(['message' => 'رمز التحقق غير صالح.'], 400);
        }

        // A referred signup only counts for the promoter once the new member verifies.
        PromotionActivity::where('member_id', $id)
            ->where('member_type', $accountType)
            ->first()
            ?->update(['is_active' => '1']);

        $account->email_verified_at = now();
        $account->email_verification_token = null;
        $account->save();

        return redirect(config('app.frontend_url').'/login');
    }
}
