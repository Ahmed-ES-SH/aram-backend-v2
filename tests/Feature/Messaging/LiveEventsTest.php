<?php

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\NotificationSent;
use App\Events\Messaging\UnreadMessageUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use App\Services\Messaging\NotificationService;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * The live chat and notification events: their channels, names and payloads, which the
 * frontend listens for, and when they are sent.
 */

function savedMessage(): Message
{
    [$sender, $receiver] = User::factory()->count(2)->create();
    $conversation = Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $sender->id,
        'participant_two_type' => User::class, 'participant_two_id' => $receiver->id,
    ]);

    return Message::create([
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id, 'receiver_type' => 'user', 'receiver_id' => $receiver->id,
    ]);
}

it('sends a chat message on its conversation channel', function () {
    $message = savedMessage();
    $event = new MessageSent($message);

    expect($event->broadcastOn()->name)->toBe("private-conversation.{$message->conversation_id}")
        ->and($event->broadcastAs())->toBe('MessageSent')
        ->and($event->broadcastWith())->toMatchArray([
            'id' => $message->id, 'conversation_id' => $message->conversation_id,
            'sender_id' => $message->sender_id, 'sender_type' => 'user', 'receiver_id' => $message->receiver_id,
            'message' => 'hi', 'message_type' => 'text', 'is_read' => false, 'attachment' => null,
        ])
        ->and(array_keys($event->broadcastWith()))->toContain('created_at');
});

it('sends the unread count on the receiver\'s account channel', function () {
    $message = savedMessage();
    $event = new UnreadMessageUpdated($message, 3);

    expect($event->broadcastOn()->name)->toBe("private-account.user.{$message->receiver_id}")
        ->and($event->broadcastAs())->toBe('UnreadMessageUpdated')
        ->and($event->broadcastWith())->toMatchArray(['conversation_id' => $message->conversation_id, 'unread_count' => 3])
        ->and($event->broadcastWith()['message'])->toMatchArray([
            'id' => $message->id, 'message' => 'hi', 'is_read' => false,
            'created_at' => $message->created_at->toDateTimeString(),
        ]);
});

it('sends a notification with its sender on the recipient\'s notification channel', function () {
    $sender = User::factory()->create();
    $notification = Notification::forceCreate([
        'content' => 'Hello', 'is_read' => 0, 'recipient_type' => 'organization', 'recipient_id' => 7,
        'sender_type' => 'user', 'sender_id' => $sender->id,
    ]);
    $event = new NotificationSent($notification, $sender);

    expect($event->broadcastOn()->name)->toBe('private-notifications.organization.7')
        ->and($event->broadcastAs())->toBe('NotificationSent')
        ->and($event->broadcastWith())->toMatchArray([
            'content' => 'Hello', 'recipient_id' => 7, 'recipient_type' => 'organization',
            'sender_id' => $sender->id, 'sender_type' => 'user', 'is_read' => 0,
        ])
        ->and($event->broadcastWith()['sender']['id'])->toBe($sender->id);
});

it('queues the live events on the queue the workers listen to', function (string $class) {
    $message = savedMessage();
    $event = match ($class) {
        MessageSent::class => new MessageSent($message),
        UnreadMessageUpdated::class => new UnreadMessageUpdated($message, 1),
        NotificationSent::class => new NotificationSent(Notification::forceCreate([
            'content' => 'Hello', 'is_read' => 0, 'recipient_type' => 'user', 'recipient_id' => 1,
            'sender_type' => 'user', 'sender_id' => 1,
        ]), null),
    };

    // Workers run `queue:work --queue=broadcasts,default`; another queue name would never be sent.
    expect($event)->not->toBeInstanceOf(ShouldBroadcastNow::class)
        ->and($event->broadcastQueue())->toBe('broadcasts');
})->with([MessageSent::class, UnreadMessageUpdated::class, NotificationSent::class]);

it('sends nothing for a notification whose transaction is rolled back', function () {
    $user = User::factory()->create();

    try {
        DB::transaction(function () use ($user) {
            app(NotificationService::class)->sendNotification([
                'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $user->id,
                'sender_type' => 'user', 'sender_id' => $user->id,
            ], $user);

            throw new RuntimeException('booking failed');
        });
    } catch (RuntimeException) {
    }

    expect(Notification::count())->toBe(0);
    Event::assertNotDispatched(NotificationSent::class);
});

it('sends a notification once its transaction commits', function () {
    $user = User::factory()->create();

    DB::transaction(fn () => app(NotificationService::class)->sendNotification([
        'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $user->id,
        'sender_type' => 'user', 'sender_id' => $user->id,
    ], $user));

    Event::assertDispatchedTimes(NotificationSent::class, 1);
});

it('sends one notification per recipient in a bulk send', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $recipients = User::factory()->count(3)->create();

    actingAsAccount($admin)->postJson('/api/dashboard/notifications/bulk', [
        'content' => 'Hello', 'recipient_type' => 'user', 'user_ids' => $recipients->pluck('id')->all(),
        'sender_type' => 'user', 'sender_id' => $admin->id,
    ])->assertOk();

    foreach ($recipients as $recipient) {
        Event::assertDispatched(NotificationSent::class, fn ($event) => $event->broadcastOn()->name === "private-notifications.user.{$recipient->id}");
    }
});
