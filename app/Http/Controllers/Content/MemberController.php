<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Mail\NewsletterConfirmation;
use App\Models\Member;
use App\Support\Helpers\TextNormalizer;
use App\Support\Http\ApiResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class MemberController extends Controller
{
    use ApiResponse;

    /**
     * List newsletter members, filtered by email with `query`.
     *
     * Admin only. 20 per page; answers 404 when there are none.
     */
    public function index(Request $request)
    {
        $request->validate([
            'query' => 'nullable|string',
        ]);

        $members = Member::query();

        if ($request->filled('query')) {
            TextNormalizer::whereContains($members, ['email'], $request->input('query'));
        }

        $members = $members->paginate(20);

        if ($members->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($members, 200);
    }

    /**
     * List every confirmed newsletter member's email.
     *
     * Admin only.
     */
    public function getMembersEmails()
    {
        $membersEmails = Member::confirmed()->pluck('email')->toArray();

        return $this->successResponse($membersEmails, 200);
    }

    /**
     * Subscribe an email to the newsletter.
     *
     * Sends a confirmation link to the address; the member gets newsletters only after opening
     * it. The answer is the same whether or not the address was already subscribed. Five
     * sign-ups a minute per IP address and three a day per address.
     *
     * @unauthenticated
     */
    public function subscribe(Request $request)
    {
        $data = $request->validate([
            'email' => 'required|email|max:255',
        ]);

        $member = Member::firstOrCreate(['email' => $data['email']]);

        if ($member->confirmed_at === null) {
            Mail::to($member->email)->send(new NewsletterConfirmation($member->confirmUrl()));
        }

        return response()->json(['message' => 'Check your email to confirm your subscription.'], 202);
    }

    /**
     * Confirm a newsletter sign-up from the link in the confirmation email.
     *
     * The link is signed and expires after 7 days. Redirects to the frontend, with
     * `newsletter=invalid` when the member was removed since.
     *
     * @unauthenticated
     */
    public function confirm(int $member): RedirectResponse
    {
        // Looked up here and not by the route, so that an unsigned link is refused first.
        $member = Member::find($member);

        if ($member === null) {
            return $this->toFrontend('invalid');
        }

        if ($member->confirmed_at === null) {
            $member->forceFill(['confirmed_at' => now()])->save();
        }

        return $this->toFrontend('confirmed');
    }

    /**
     * Unsubscribe from the link in a newsletter, or by a mail app's one-click unsubscribe.
     *
     * The link is signed and does not expire. Redirects to the frontend, also when it was used before.
     *
     * @unauthenticated
     */
    public function unsubscribeByLink(int $member): RedirectResponse
    {
        Member::destroy($member);

        return $this->toFrontend('unsubscribed');
    }

    /**
     * The frontend home page, told what happened with `?newsletter=`.
     */
    private function toFrontend(string $newsletterState): RedirectResponse
    {
        return redirect()->away(rtrim((string) config('app.frontend_url'), '/').'/?newsletter='.$newsletterState);
    }

    /**
     * Remove a newsletter member.
     *
     * Admin only.
     */
    public function unsubscribe($id)
    {
        $member = Member::findOrFail($id);
        $member->delete();

        return $this->successResponse([], 200, 'Member Deleted Successfully');
    }
}
