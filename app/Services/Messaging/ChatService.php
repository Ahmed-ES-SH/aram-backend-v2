<?php

namespace App\Services\Messaging;

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\UnreadMessageUpdated;
use App\Models\Message;
use App\Services\Media\ImageService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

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
            $message = $this->save(Arr::except($data, ['attachment']), $data['attachment'] ?? null);

            broadcast(new MessageSent($message));

            if (! $this->receiverIsViewing($message)) {
                broadcast(new UnreadMessageUpdated($message, $this->unreadCountForReceiver($message)));
            }

            return ['success' => true, 'message' => $message];
        } catch (\Exception $e) {
            return ['success' => false, 'error' => $e->getMessage()];
        }
    }

    /**
     * Saves the message with its attachment, or neither.
     *
     * @param  array<string, mixed>  $data
     */
    private function save(array $data, ?UploadedFile $attachment): Message
    {
        return DB::transaction(function () use ($data, $attachment) {
            $message = Message::create($data);

            try {
                if ($attachment !== null) {
                    $this->imageService->uploadChatAttachment($attachment, $message);
                }

                // The conversation list is ordered by updated_at.
                $message->conversation()->touch();
            } catch (Throwable $e) {
                // The rollback removes the row, not a file that is already in its folder.
                $this->imageService->deleteStored([$message->attachment], 'attachments/messages');

                throw $e;
            }

            return $message;
        });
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
