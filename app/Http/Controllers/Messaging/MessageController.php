<?php

namespace App\Http\Controllers\Messaging;

use App\Http\Controllers\Controller;
use App\Http\Requests\Messaging\StoreMessageRequest;
use App\Models\Conversation;
use App\Models\Message;
use App\Services\Media\ImageService;
use App\Services\Messaging\ChatService;
use App\Support\Auth\AccountAccess;
use App\Support\Http\ApiResponse;
use Illuminate\Http\Request;

class MessageController extends Controller
{
    use ApiResponse;

    public function __construct(private ChatService $chat, private ImageService $images) {}

    /**
     * Send a message in a conversation the caller is part of.
     *
     * Send as multipart/form-data when it has an attachment. The message goes out live to the conversation.
     * Answers 403 once either side has blocked the other.
     */
    public function store(StoreMessageRequest $request)
    {
        $data = $request->validated();
        $account = $request->user();

        $conversation = Conversation::find($data['conversation_id']);
        $receiver = $conversation?->otherParticipant($account);
        if (! $receiver) {
            return $this->notParticipant();
        }

        if ($conversation->blocks()->exists()) {
            return $this->errorResponse(__('messaging.conversation_blocked'), 403);
        }

        $response = $this->chat->sendMessage([
            ...$data,
            'sender_id' => $account->id,
            'sender_type' => AccountAccess::type($account),
            'receiver_id' => $receiver['id'],
            'receiver_type' => $receiver['type'],
        ]);

        if (! $response['success']) {
            return $this->errorResponse($response['error'], 500);
        }

        return response()->json(['message' => __('messaging.message_sent'), 'data' => $response['message']], 201);
    }

    /**
     * Delete one of the caller's own messages, with its attachment.
     */
    public function destroy(Request $request, Message $message)
    {
        if (! AccountAccess::owns($request->user(), $message->sender_type, $message->sender_id)) {
            return $this->errorResponse(__('messaging.own_messages_only'), 403);
        }

        if (isset($message->attachment)) {
            $this->images->deleteChatAttachment($message);
        }

        $message->delete();

        return response()->json(['message' => __('messaging.message_deleted')]);
    }

    /**
     * Mark the messages the other participant sent in a conversation as read.
     */
    public function markRead(Request $request, Conversation $conversation)
    {
        $other = $conversation->otherParticipant($request->user());
        if (! $other) {
            return $this->notParticipant();
        }

        $updated = Message::where('conversation_id', $conversation->id)
            ->where('sender_id', $other['id'])
            ->where('sender_type', $other['type'])
            ->where('is_read', false)
            ->update(['is_read' => true]);

        return response()->json([
            'message' => $updated ? __('messaging.messages_marked_read') : __('messaging.no_unread_messages'),
            'updated_count' => $updated,
        ]);
    }

    /**
     * Deprecated shape of markRead(): the conversation comes in the body.
     */
    public function markReadLegacy(Request $request)
    {
        $request->validate(['conversation_id' => 'required|integer|exists:conversations,id']);

        return $this->markRead($request, Conversation::findOrFail($request->conversation_id));
    }

    /**
     * The same answer as for a conversation that does not exist, so ids can't be probed.
     */
    private function notParticipant()
    {
        return $this->errorResponse(__('messaging.conversation_not_found'), 404);
    }
}
