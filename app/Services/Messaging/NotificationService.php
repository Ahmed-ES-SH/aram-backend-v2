<?php

namespace App\Services\Messaging;

use App\Events\Messaging\NotificationSent;
use App\Models\Notification;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class NotificationService
{
    /**
     * Save a notification and send it live to its recipient.
     */
    public function sendNotification(array $data, ?Model $sender)
    {
        try {
            $notification = Notification::create($data);

            broadcast(new NotificationSent($notification, $sender));

            return ['success' => true, 'notification' => $notification];
        } catch (\Exception $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Save one notification per recipient and send each one live.
     *
     * $data['user_ids'] is an array or a JSON-encoded array of recipient ids, all of type $type.
     */
    public function sendMultipleNotifications(array $data, $sender, $type = 'user')
    {
        try {
            $userIds = is_array($data['user_ids'])
                ? $data['user_ids']
                : json_decode($data['user_ids']);

            // One transaction for all the rows: one commit instead of one per recipient.
            // The live events go out once it commits.
            $createdNotifications = DB::transaction(function () use ($userIds, $type, $data, $sender) {
                $created = [];

                foreach ($userIds as $userId) {
                    $notification = Notification::create([
                        'recipient_id' => $userId,
                        'recipient_type' => $type,
                        'content' => $data['content'],
                        'sender_id' => $sender->id,
                        'sender_type' => $sender->account_type ?? $data['sender_type'],
                        'is_read' => 0,
                    ]);
                    $created[] = $notification;

                    broadcast(new NotificationSent($notification, $sender));
                }

                return $created;
            });

            return [
                'success' => true,
                'message' => 'Notifications sent successfully.',
                'notifications' => $createdNotifications,
            ];
        } catch (\Exception $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }
}
