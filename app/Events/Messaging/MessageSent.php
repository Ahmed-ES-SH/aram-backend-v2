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
 * A new chat message, sent live to everyone subscribed to its conversation.
 */
final class MessageSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, UsesBroadcastQueue;

    private int $conversationId;

    /** @var array<string, mixed> */
    private array $payload;

    // The payload is built here, not on the queue worker, so clients get the message as it was
    // saved even if it is changed or deleted before the worker runs.
    public function __construct(Message $message)
    {
        $this->conversationId = $message->conversation_id;
        $this->payload = [
            'id' => $message->id,
            'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id,
            'sender_type' => $message->sender_type,
            'receiver_id' => $message->receiver_id,
            'message' => $message->message,
            'message_type' => $message->message_type,
            'is_read' => false,
            'attachment' => $message->attachment ?? null,
            'created_at' => $message->created_at,
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('conversation.'.$this->conversationId);
    }

    public function broadcastAs(): string
    {
        return 'MessageSent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
