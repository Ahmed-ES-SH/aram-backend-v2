<?php

namespace App\Events\Messaging;

use App\Events\Messaging\Concerns\UsesBroadcastQueue;
use App\Models\Notification;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * A saved notification, sent live to its recipient's notification channel.
 */
final class NotificationSent implements ShouldBroadcast, ShouldDispatchAfterCommit
{
    use Dispatchable, InteractsWithSockets, UsesBroadcastQueue;

    private string $recipientChannel;

    /** @var array<string, mixed> */
    private array $payload;

    // The sender is copied as an array now, so it keeps the columns the caller selected
    // instead of being reloaded in full by the queue worker.
    public function __construct(Notification $notification, ?Model $sender)
    {
        $this->recipientChannel = 'notifications.'.$notification->recipient_type.'.'.$notification->recipient_id;
        $this->payload = [
            'content' => $notification->content,
            'recipient_id' => $notification->recipient_id,
            'recipient_type' => $notification->recipient_type,
            'sender_id' => $notification->sender_id,
            'sender_type' => $notification->sender_type,
            'sender' => $sender?->toArray(),
            'created_at' => $notification->created_at,
            'is_read' => 0,
        ];
    }

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel($this->recipientChannel);
    }

    public function broadcastAs(): string
    {
        return 'NotificationSent';
    }

    /**
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->payload;
    }
}
