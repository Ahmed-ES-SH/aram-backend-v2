<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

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
            $search = $request->input('query');
            $members->where('email', 'LIKE', "%{$search}%");
        }

        $members = $members->paginate(20);

        if ($members->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->paginationResponse($members, 200);
    }

    /**
     * List every newsletter member's email.
     *
     * Admin only.
     */
    public function getMembersEmails()
    {
        $membersEmails = Member::pluck('email')->toArray();

        return $this->successResponse($membersEmails, 200);
    }

    /**
     * Subscribe an email to the newsletter.
     *
     * Answers 422 when the email is already subscribed. Five sign-ups a minute per IP address.
     *
     * @unauthenticated
     */
    public function subscribe(Request $request)
    {
        $request->validate([
            'email' => 'required|email|unique:members,email',
        ]);

        Member::create(['email' => $request->email]);

        return response()->json(['message' => 'Subscription successful!'], 201);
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
