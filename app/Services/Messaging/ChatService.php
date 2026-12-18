<?php

namespace App\Services\Messaging;

use App\Models\Message;
use App\Services\Media\ImageService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Pusher\Pusher;

class ChatService
{
    protected $pusher;

    protected $imageService;

    public function __construct(ImageService $imageService, Pusher $pusher)
    {
        $this->pusher = $pusher;
        $this->imageService = $imageService;
    }

    /**
     * إرسال رسالة في المحادثة عبر Pusher
     */
    public function sendMessage(array $data)
    {
        try {
            // ✅ حفظ الرسالة
            $message = Message::create(Arr::except($data, ['attachment']));

            // ✅ معالجة المرفقات إن وجدت
            if (isset($data['attachment'])) {
                $this->imageService->uploadChatAttachment($data['attachment'], $message);
            }

            // ✅ تحديد المستقبل بناءً على المحادثة
            $receiverId = $message->receiver_id;

            // ✅ إرسال الرسالة عبر Pusher
            $this->pusher->trigger(
                'private-conversation.'.$message->conversation_id,
                'MessageSent',
                [
                    'id' => $message->id,
                    'conversation_id' => $message->conversation_id,
                    'sender_id' => $message->sender_id,
                    'sender_type' => $message->sender_type,
                    'receiver_id' => $receiverId,
                    'message' => $message->message,
                    'message_type' => $message->message_type,
                    'is_read' => false,
                    'attachment' => $message->attachment ?? null,
                    'created_at' => $message->created_at,
                ]
            );

            // ✅ تحقق من المحادثة النشطة للمستقبل
            // Same key as ConversationService::setActive.
            $activeConversation = Cache::get("participant:{$message->receiver_type}:{$receiverId}:active_conversation");

            if ($activeConversation != $message->conversation_id) {
                // ✅ حساب عدد الرسائل غير المقروءة للمستقبل
                $unreadCount = Message::where('conversation_id', $message->conversation_id)
                    ->where('receiver_id', $receiverId)
                    ->where('receiver_type', $message->receiver_type)
                    ->where('is_read', false)
                    ->count();

                // ✅ إرسال إشعار للمستقبل لتحديث العداد
                $this->pusher->trigger(
                    'private-account.'.$message->receiver_type.'.'.$receiverId,
                    'UnreadMessageUpdated',
                    [
                        'conversation_id' => $message->conversation_id,
                        'unread_count' => $unreadCount,
                        'message' => [
                            'id' => $message->id,
                            'conversation_id' => $message->conversation_id,
                            'sender_id' => $message->sender_id,
                            'sender_type' => $message->sender_type,
                            'message' => $message->message,
                            'is_read' => false,
                            'attachment' => $message->attachment ?? null,
                            'created_at' => $message->created_at->toDateTimeString(),
                        ],
                    ]
                );
            }

            return ['success' => true, 'message' => $message];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }
}
