<?php

namespace App\Http\Controllers\Users;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\StoreFamilyMemberRequest;
use App\Models\FamilyMember;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Http\ApiResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Family links between users. A link starts as a pending request from one user to
 * another; accepting it stores the link in both directions, so each side lists the other.
 */
class FamilyMemberController extends Controller
{
    use ApiResponse;

    private const PROFILE_COLUMNS = 'id,name,image,birth_date,phone,gender';

    /** All that either side sees of the other until a request is accepted. */
    private const PENDING_COLUMNS = 'id,name,image';

    /** Profile fields shown only once both sides have agreed to the link. */
    private const PRIVATE_FIELDS = ['birth_date', 'phone', 'gender'];

    public function __construct(private readonly NotificationService $notifications) {}

    /**
     * List my family.
     *
     * Every link where I am either side, whatever its status. Both users' phone, birth date and
     * gender are shown only on accepted links.
     */
    public function index(Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $family = FamilyMember::with('member:'.self::PROFILE_COLUMNS, 'user:'.self::PROFILE_COLUMNS)
            ->where('user_id', $userId)
            ->orWhere('family_member_id', $userId)
            ->get()
            ->each(fn (FamilyMember $link) => $this->hidePrivateFieldsUnlessAccepted($link));

        return $this->successResponse($family, 200);
    }

    /**
     * List requests waiting for me.
     *
     * Pending requests sent to me. Answers 404 with an empty body when there are none.
     */
    public function pendingRequests(Request $request): JsonResponse
    {
        $requests = FamilyMember::with('member:'.self::PENDING_COLUMNS)
            ->where('family_member_id', $request->user()->id)
            ->where('status', 'pending')
            ->get();

        if ($requests->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->successResponse($requests, 200);
    }

    /**
     * Send a family request.
     *
     * Refused with 422 when the user is me, or when a pending or accepted link already
     * exists in either direction. The other user gets a notification.
     */
    public function store(StoreFamilyMemberRequest $request): JsonResponse
    {
        $user = $request->user();
        $targetId = (int) $request->input('family_member_id');

        if ($targetId === $user->id) {
            return response()->json([
                'message' => [
                    'en' => 'You cannot add yourself as a family member.',
                    'ar' => 'لا يمكنك إضافة نفسك كأحد أفراد العائلة.',
                ],
            ], 422);
        }

        $existing = $this->findOpenLink($user->id, $targetId);

        if ($existing !== null) {
            return response()->json(['message' => $this->openLinkMessage($existing)], 422);
        }

        $relationship = $request->input('relationship');

        $family = DB::transaction(function () use ($user, $targetId, $relationship) {
            $family = FamilyMember::create([
                'user_id' => $user->id,
                'family_member_id' => $targetId,
                'relationship' => $relationship,
                'status' => 'pending',
            ]);

            $this->notifyUser($user->id, $targetId, fn (User $sender): string => sprintf(
                '%s لقد أرسل لك طلب تسجيل عائلي للانضمام إلى "%s".',
                $sender->name,
                $relationship ?? 'عضو في السجل العائلي'
            ));

            return $family;
        });

        $family->load(['user:'.self::PENDING_COLUMNS, 'member:'.self::PENDING_COLUMNS]);

        return $this->successResponse($family, 201);
    }

    /**
     * Accept a family request.
     *
     * `id` is the request's id. Only the user the request was sent to can accept it. Stores
     * the reverse link too and notifies the sender.
     */
    public function accept(int $id, Request $request): JsonResponse
    {
        $user = $request->user();
        $requestRecord = $this->findPendingRequestTo($user->id, $id);

        if ($requestRecord === null) {
            return response()->json([
                'message' => 'Pending family request not found or you are not authorized to accept it.',
            ], 404);
        }

        DB::transaction(function () use ($requestRecord, $user) {
            $requestRecord->update(['status' => 'accepted']);

            // An existing reverse link keeps its own relationship label.
            $reverse = FamilyMember::firstOrNew(['user_id' => $user->id, 'family_member_id' => $requestRecord->user_id]);
            if (! $reverse->exists) {
                $reverse->relationship = $requestRecord->relationship;
            }
            $reverse->status = 'accepted';
            $reverse->save();

            $this->notifyUser($user->id, $requestRecord->user_id, fn (User $sender): string => sprintf(
                'تم قبول طلبك للانضمام إلى السجل العائلي من قبل %s.',
                $sender->name
            ));
        });

        return $this->successResponse([], 200, 'Family request accepted successfully.');
    }

    /**
     * Reject a family request.
     *
     * `id` is the request's id. Only the user the request was sent to can reject it. The
     * sender is notified.
     */
    public function reject(int $id, Request $request): JsonResponse
    {
        $user = $request->user();
        $requestRecord = $this->findPendingRequestTo($user->id, $id);

        if ($requestRecord === null) {
            return response()->json([
                'message' => 'لم يتم العثور على طلب عائلي معلق أو أنك غير مخول لرفضه.',
            ], 404);
        }

        DB::transaction(function () use ($requestRecord, $user) {
            $requestRecord->update(['status' => 'rejected']);

            $this->notifyUser($user->id, $requestRecord->user_id, fn (User $sender): string => sprintf(
                'قام %s برفض دعوتك للانضمام إلى السجل العائلي.',
                $sender->name
            ));
        });

        return $this->successResponse([], 200, 'تم رفض الدعوة بنجاح.');
    }

    /**
     * Remove a family link or cancel a request.
     *
     * `id` is the link's id; either side may remove it. Removing an accepted link also
     * removes the reverse link.
     */
    public function destroy(int $id, Request $request): JsonResponse
    {
        $userId = $request->user()->id;

        $record = FamilyMember::where('id', $id)
            ->where(fn ($query) => $query->where('user_id', $userId)->orWhere('family_member_id', $userId))
            ->first();

        if ($record === null) {
            return response()->json([
                'message' => 'Family relation not found or you are not authorized to delete it.',
            ], 404);
        }

        if ($record->status === 'accepted') {
            FamilyMember::where('user_id', $record->family_member_id)
                ->where('family_member_id', $record->user_id)
                ->delete();
        }

        $record->delete();

        return $this->successResponse([[], 200, 'Family relation/request deleted successfully.']);
    }

    private function findPendingRequestTo(int $recipientId, int $requestId): ?FamilyMember
    {
        return FamilyMember::where('id', $requestId)
            ->where('family_member_id', $recipientId)
            ->where('status', 'pending')
            ->first();
    }

    private function findOpenLink(int $userId, int $otherId): ?FamilyMember
    {
        return FamilyMember::where(fn ($query) => $query->where('user_id', $userId)->where('family_member_id', $otherId))
            ->orWhere(fn ($query) => $query->where('user_id', $otherId)->where('family_member_id', $userId))
            ->whereIn('status', ['pending', 'accepted'])
            ->first();
    }

    /**
     * @return array{en: string, ar: string}
     */
    private function openLinkMessage(FamilyMember $existing): array
    {
        return $existing->status === 'accepted'
            ? [
                'en' => 'A family relation already exists between you and this user.',
                'ar' => 'علاقة عائلية موجودة بالفعل بينك وبين هذا المستخدم.',
            ]
            : [
                'en' => 'A family request is already pending between you and this user.',
                'ar' => 'يوجد بالفعل طلب عائلي قيد الانتظار بينك وبين هذا المستخدم.',
            ];
    }

    /**
     * @param  callable(User): string  $content  builds the text from the sender
     */
    private function notifyUser(int $senderId, int $recipientId, callable $content): void
    {
        // The sender is looked up as a user by id. With an organization token that is a
        // different account; kept as is until these routes accept user tokens only.
        $sender = User::find($senderId);

        $this->notifications->sendNotification([
            'content' => $content($sender),
            'recipient_id' => $recipientId,
            'recipient_type' => 'user',
            'sender_id' => $senderId,
            'sender_type' => 'user',
        ], $sender);
    }

    private function hidePrivateFieldsUnlessAccepted(FamilyMember $link): void
    {
        if ($link->status === 'accepted') {
            return;
        }

        $link->user?->makeHidden(self::PRIVATE_FIELDS);
        $link->member?->makeHidden(self::PRIVATE_FIELDS);
    }
}
