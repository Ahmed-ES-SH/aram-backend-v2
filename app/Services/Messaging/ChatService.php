<?php

namespace App\Services\Messaging;

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\UnreadMessageUpdated;
use App\Models\Message;
use App\Services\Media\ImageService;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;

class ChatService
{
    public function __construct(private ImageService $imageService) {}

    /**
     * Save a chat message and send it live to the conversation.
     *
     * The receiver also gets their new unread count, unless they have this conversation open.
     */
    public function sendMessage(array $data)
    {
        try {
            $message = Message::create(Arr::except($data, ['attachment']));

            if (isset($data['attachment'])) {
                $this->imageService->uploadChatAttachment($data['attachment'], $message);
            }

            // The conversation list is ordered by updated_at.
            $message->conversation()->touch();

            broadcast(new MessageSent($message));

            if (! $this->receiverIsViewing($message)) {
                broadcast(new UnreadMessageUpdated($message, $this->unreadCountForReceiver($message)));
            }

            return ['success' => true, 'message' => $message];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    private function receiverIsViewing(Message $message): bool
    {
        // Same key as ConversationService::setActive.
        $activeConversation = Cache::get("participant:{$message->receiver_type}:{$message->receiver_id}:active_conversation");

        return $activeConversation == $message->conversation_id;
    }

    private function unreadCountForReceiver(Message $message): int
    {
        return Message::where('conversation_id', $message->conversation_id)
            ->where('receiver_id', $message->receiver_id)
            ->where('receiver_type', $message->receiver_type)
            ->where('is_read', false)
            ->count();
    }
}
