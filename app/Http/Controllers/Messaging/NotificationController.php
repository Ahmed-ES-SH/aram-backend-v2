<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\SendBulkNotificationRequest;
use App\Http\Requests\Messaging\SendNotificationRequest;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationController extends Controller
{
    use ApiResponse;

    public function __construct(private NotificationService $notifications) {}

    /**
     * Send a notification to one account.
     *
     * The sender is always the caller.
     */
    public function send(SendNotificationRequest $request)
    {
        $account = $request->user();
        $data = [...$request->validated(), 'sender_id' => $account->id, 'sender_type' => AccountAccess::type($account)];

        $result = $this->notifications->sendNotification($data, $this->senderProfile($data['sender_type'], $data['sender_id']));

        if (! $result['success']) {
            return $this->errorResponse('Notification sending failed. Reason: '.$result['message'], 500);
        }

        return $this->successResponse($result['notification'], 200);
    }

    /**
     * Send one notification to many accounts, once to each.
     *
     * The sender is the caller unless the request names another account.
     */
    public function sendBulk(SendBulkNotificationRequest $request)
    {
        $data = $request->validated();
        $data['user_ids'] = array_unique(array_map('intval', $data['user_ids']));
        $account = $request->user();
        $data['sender_type'] ??= AccountAccess::type($account);
        $data['sender_id'] ??= $account->id;

        $sender = $this->senderProfile($data['sender_type'], (int) $data['sender_id']);
        if (! $sender) {
            return $this->errorResponse(__('messaging.sender_not_found'), 404);
        }

        $result = $this->notifications->sendMultipleNotifications($data, $sender, $data['recipient_type']);

        if (! $result['success']) {
            return $this->errorResponse('Notifications sending failed. Reason: '.$result['message'], 500);
        }

        return $this->successResponse($result['notifications'], 200);
    }

    /**
     * List an account's notifications, newest first, 30 a page.
     *
     * Only the account itself or an admin may read them.
     */
    public function forAccount(Request $request)
    {
        [$type, $id] = $this->routeAccount($request);
        if (! AccountAccess::canManage($request->user(), $type, $id)) {
            return $this->forbidden();
        }

        $notifications = $this->queryFor($type, $id)->paginate(30);
        $this->loadParties($notifications->getCollection());

        return $this->paginationResponse($notifications, 200);
    }

    /**
     * List an account's ten newest notifications.
     *
     * Only the account itself or an admin may read them.
     */
    public function latest(Request $request)
    {
        [$type, $id] = $this->routeAccount($request);
        if (! AccountAccess::canManage($request->user(), $type, $id)) {
            return $this->forbidden();
        }

        $notifications = $this->queryFor($type, $id)->limit(10)->get();
        if ($notifications->isEmpty()) {
            return $this->noContentResponse();
        }

        return $this->successResponse($this->loadParties($notifications), 200);
    }

    /**
     * Mark all of the caller's notifications as read.
     *
     * Answers 404 when there is nothing unread.
     */
    public function markAllRead(Request $request)
    {
        $account = $request->user();
        $type = AccountAccess::type($account);

        // The deprecated address still names the account; it must be the caller.
        if ($request->route('id') !== null && ! AccountAccess::owns($account, $type, (int) $request->route('id'))) {
            return $this->forbidden();
        }

        $updated = Notification::where('recipient_id', $account->id)
            ->where('recipient_type', $type)
            ->where('is_read', 0)
            ->update(['is_read' => 1]);

        if ($updated === 0) {
            return $this->errorResponse(__('messaging.no_unread_notifications'), 404);
        }

        return $this->successResponse(__('messaging.notifications_marked_read'), 200);
    }

    /**
     * @return array{0: string, 1: int}
     */
    private function routeAccount(Request $request): array
    {
        return [(string) $request->route('type'), (int) $request->route('id')];
    }

    private function queryFor(string $type, int $id)
    {
        return Notification::where('recipient_id', $id)->where('recipient_type', $type)->latest();
    }

    /**
     * Load each notification's sender and recipient with the same public fields for both account types.
     */
    private function loadParties(Collection $notifications): Collection
    {
        $columns = [
            'user' => ['id', 'name', 'image'],
            'organization' => ['id', 'title as name', 'logo as image'],
        ];

        // One query per party and account type, however many notifications there are.
        foreach (['sender', 'recipient'] as $party) {
            foreach ($notifications->groupBy("{$party}_type") as $type => $group) {
                if (isset($columns[$type])) {
                    $group->load([$party => fn ($query) => $query->select($columns[$type])]);
                }
            }
        }

        return $notifications;
    }

    private function senderProfile(string $type, int $id): User|Organization|null
    {
        return $type === 'user'
            ? User::where('id', $id)->select('id', 'name', 'image', 'account_type')->first()
            : Organization::where('id', $id)->select('id', 'title as name', 'logo as image', 'account_type')->first();
    }

    private function forbidden(): JsonResponse
    {
        return $this->errorResponse(__('messaging.notifications_forbidden'), 403);
    }
}
