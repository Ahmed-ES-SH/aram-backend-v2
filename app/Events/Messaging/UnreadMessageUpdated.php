<?php

namespace App\Events\Messaging;

use App\Events\Messaging\Concerns\UsesBroadcastQueue;
use App\Models\Message;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Tells a message's receiver how many unread messages they now have in that conversation.
 * Sent on the receiver's own account channel, so it reaches them on every page.
 */
final class UnreadMessageUpdated implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, UsesBroadcastQueue;

    private string $receiverChannel;

    /** @var array<string, mixed> */
    private array $payload;

    public function __construct(Message $message, int $unreadCount)
    {
        $this->receiverChannel = 'account.'.$message->receiver_type.'.'.$message->receiver_id;
        $this->payload = [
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
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->receiverChannel);
    }

    public function broadcastAs(): string
    {
        return 'UnreadMessageUpdated';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
