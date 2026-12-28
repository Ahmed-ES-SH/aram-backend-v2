<?php

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\NotificationSent;
use App\Events\Messaging\UnreadMessageUpdated;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

/*
 * Regression tests for bugs fixed in the Messaging cleanup.
 */

it('deletes the message named in the address', function () {
    [$sender, $receiver] = User::factory()->count(2)->create();
    $message = Message::create([
        'conversation_id' => chatBetween($sender, $receiver)->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id, 'receiver_type' => 'user', 'receiver_id' => $receiver->id,
    ]);

    actingAsAccount($sender)->deleteJson("/api/messages/{$message->id}")->assertOk();

    expect(Message::find($message->id))->toBeNull();
});

it('matches conversation participants by account type', function () {
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = chatBetween($one, $two);
    $message = Message::create([
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $two->id, 'receiver_type' => 'user', 'receiver_id' => $one->id,
    ]);
    $namesake = App\Models\Organization::factory()->create();
    $namesake->forceFill(['id' => $one->id])->save();

    actingAsAccount($namesake)->postJson('/api/conversation/mark-as-read', ['conversation_id' => $conversation->id])->assertNotFound();
    actingAsAccount($namesake)->postJson("/api/conversations/{$conversation->id}/block", [
        'conversation_id' => $conversation->id, 'blocked_user' => $two->id,
    ])->assertNotFound();
    expect($message->fresh()->is_read)->toBeFalsy();

    actingAsAccount($one)->postJson('/api/conversation/mark-as-read', ['conversation_id' => $conversation->id])->assertOk();
    expect($message->fresh()->is_read)->toBeTruthy();
});

it('sends to the other participant and skips the unread push while they have the chat open', function () {
    [$one, $two, $stranger] = User::factory()->count(3)->create();
    $conversation = chatBetween($one, $two);

    actingAsAccount($two)->postJson('/api/active-conversation', ['conversation_id' => $conversation->id])->assertOk();
    actingAsAccount($one)->postJson('/api/send-message', [
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $one->id, 'receiver_type' => 'user', 'receiver_id' => $stranger->id,
    ])->assertCreated();

    expect(Message::first()->receiver_id)->toBe($two->id);
    Event::assertDispatchedTimes(MessageSent::class, 1);
    Event::assertDispatched(MessageSent::class, fn (MessageSent $event) => $event->broadcastOn()->name === "private-conversation.{$conversation->id}");
    Event::assertNotDispatched(UnreadMessageUpdated::class);
});

it('moves a conversation to the top of the list when a message is sent in it', function () {
    [$me, $first, $second] = User::factory()->count(3)->create();
    $older = chatBetween($me, $first);
    $newer = chatBetween($me, $second);
    $older->forceFill(['updated_at' => now()->subDays(2)])->saveQuietly();
    $newer->forceFill(['updated_at' => now()->subDay()])->saveQuietly();

    actingAsAccount($me)->postJson('/api/messages', ['conversation_id' => $older->id, 'message' => 'hi', 'message_type' => 'text'])
        ->assertCreated();

    expect(actingAsAccount($me)->getJson('/api/conversations')->json('data.*.id'))->toBe([$older->id, $newer->id]);
});

it('shows only public details of the participants when a chat starts', function () {
    $me = User::factory()->create();
    $other = User::factory()->create(['phone' => '0999888777', 'birth_date' => '1990-01-02']);
    $body = ['participant_one_type' => 'user', 'participant_one_id' => $me->id, 'participant_two_type' => 'user', 'participant_two_id' => $other->id];

    // The first call creates the conversation, the second finds it.
    foreach (range(1, 2) as $call) {
        $participant = actingAsAccount($me)->postJson('/api/conversations', $body)->assertCreated()->json('data.participant_two');

        expect(array_keys($participant))->toEqualCanonicalizing(['id', 'name', 'image', 'account_type']);
    }
});

it('validates the status of a contact message', function () {
    $message = App\Models\ContactMessage::create(['email' => 'a@example.com', 'phone_number' => '123', 'message' => 'Hello']);
    $admin = User::factory()->create(['role' => 'admin']);

    actingAsAccount($admin)->postJson("/api/update-contact-message/{$message->id}", [])->assertUnprocessable();
    actingAsAccount($admin)->postJson("/api/update-contact-message/{$message->id}", ['status' => 'closed'])->assertUnprocessable();
    actingAsAccount($admin)->postJson("/api/update-contact-message/{$message->id}", ['status' => 'resolved'])->assertOk();

    expect($message->fresh()->status)->toBe('resolved');
});

it('sends SMS with the gateway settings from config', function () {
    config(['services.ismartsms.url' => 'https://sms.example.test/send', 'services.ismartsms.user' => 'aram']);
    Illuminate\Support\Facades\Http::fake();

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/sms', ['message' => 'Hello', 'numbers' => ['96890000000']])
        ->assertOk();

    Illuminate\Support\Facades\Http::assertSent(fn ($request) => $request->url() === 'https://sms.example.test/send'
        && $request['UserId'] === 'aram');
});

it('shows an organization participant with its name and logo in the conversation list', function () {
    $user = User::factory()->create();
    $organization = App\Models\Organization::factory()->create();
    Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $user->id,
        'participant_two_type' => App\Models\Organization::class, 'participant_two_id' => $organization->id,
    ]);

    actingAsAccount($user)->getJson('/api/conversations')->assertOk()
        ->assertJsonPath('data.0.participant.name', $organization->title)
        ->assertJsonPath('data.0.participant.image', $organization->logo);
});

it('answers a notification without text with one message (MSG-3)', function () {
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/notifications', ['recipient_id' => User::factory()->create()->id, 'recipient_type' => 'user'], ['Accept-Language' => 'ar'])
        ->assertStatus(422)->assertJsonPath('errors.content', 'محتوى الإشعار مطلوب.');
});

it('refuses a notification to an account that does not exist (MSG-5)', function () {
    $user = User::factory()->create();

    // The id is a real user, but the notification is for an organization.
    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/notifications', ['recipient_id' => $user->id, 'recipient_type' => 'organization', 'content' => 'Hi'])
        ->assertStatus(422);

    expect(Notification::count())->toBe(0);
});

it('sends a bulk notification once to each account (MSG-6)', function () {
    $user = User::factory()->create();
    $body = ['recipient_type' => 'user', 'user_ids' => [$user->id, (string) $user->id], 'content' => 'Hi'];
    $admin = actingAsAccount(User::factory()->create(['role' => 'admin']));

    $admin->postJson('/api/dashboard/notifications/bulk', $body + ['sender_type' => 'organization'])->assertStatus(422);
    $admin->postJson('/api/dashboard/notifications/bulk', $body)->assertOk();

    expect(Notification::count())->toBe(1);
});

it('lets only a participant open a conversation as the active one (MSG-8)', function () {
    [$one, $two] = User::factory()->count(2)->create();
    $body = ['conversation_id' => chatBetween($one, $two)->id];

    actingAsAccount(User::factory()->create())->putJson('/api/conversations/active', $body)->assertNotFound();
    actingAsAccount($one)->putJson('/api/conversations/active', $body)->assertOk();
});

it('answers a sent message with the types the live event has (MSG-9)', function () {
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = chatBetween($one, $two);

    // A multipart form sends every value as text.
    $sent = actingAsAccount($one)->post('/api/messages', [
        'conversation_id' => (string) $conversation->id, 'message' => 'hi', 'message_type' => 'text',
    ])->assertCreated()->json('data');
    $listed = actingAsAccount($one)->getJson("/api/conversations/{$conversation->id}/messages")->json('data.0');

    expect($sent['conversation_id'])->toBe($conversation->id)->and($listed['is_read'])->toBeFalse();
});

it('answers 502 when the SMS gateway fails (MSG-4)', function (Closure $gateway, int $status) {
    Http::fake(['*' => $gateway]);

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->postJson('/api/dashboard/sms', ['message' => 'Hi', 'numbers' => ['96890000000']])
        ->assertStatus($status);
})->with([
    'sent' => [fn () => Http::response('1'), 200],
    'refused by the gateway' => [fn () => Http::response('down', 503), 502],
    'gateway not reachable' => [fn () => throw new ConnectionException('timed out'), 502],
]);

it('shows a notification\'s recipient only public details of the sender (MSG-10)', function () {
    $sender = User::factory()->create(['phone' => '0999888777', 'birth_date' => '1990-01-02']);
    $recipient = User::factory()->create();
    $notification = Notification::forceCreate([
        'content' => 'Hello', 'is_read' => false, 'recipient_type' => 'user', 'recipient_id' => $recipient->id,
        'sender_type' => 'user', 'sender_id' => $sender->id,
    ]);
    $client = actingAsAccount($recipient);

    $senders = [
        'live event' => (new NotificationSent($notification, $sender))->broadcastWith()['sender'],
        'login answer' => $this->postJson('/api/auth/login', ['login' => $recipient->email, 'password' => 'password'])->assertOk()->json('notifications.0.sender'),
        'list' => $client->getJson("/api/accounts/user/{$recipient->id}/notifications")->assertOk()->json('data.0.sender'),
    ];

    foreach ($senders as $place => $shown) {
        expect(array_diff(array_keys($shown), ['id', 'name', 'image', 'account_type']))->toBe([], $place)
            ->and($shown['id'])->toBe($sender->id);
    }
});

it('answers a new message and a new notification with is_read (MSG-201)', function () {
    [$sender, $receiver] = User::factory()->count(2)->create();
    $client = actingAsAccount($sender);

    $client->postJson('/api/messages', [
        'conversation_id' => chatBetween($sender, $receiver)->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id, 'receiver_type' => 'user', 'receiver_id' => $receiver->id,
    ])->assertCreated()->assertJsonPath('data.is_read', false);
    actingAsAccount(User::factory()->create(['role' => 'admin']))->postJson('/api/notifications', [
        'content' => 'Hello', 'recipient_id' => $receiver->id, 'recipient_type' => 'user', 'sender_id' => $sender->id, 'sender_type' => 'user',
    ])->assertSuccessful()->assertJsonPath('data.is_read', false);
});

it('answers in the language of the request (MSG-204)', function (string $language, array $texts) {
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = chatBetween($one, $two);
    $client = actingAsAccount($one);
    $block = ['conversation_id' => $conversation->id, 'blocked_user' => $two->id];

    $client->postJson('/api/conversation/mark-as-read', ['conversation_id' => $conversation->id], ['Accept-Language' => $language])
        ->assertOk()->assertJsonPath('message', $texts[0]);
    $client->postJson("/api/conversations/{$conversation->id}/block", $block, ['Accept-Language' => $language])->assertOk();
    $client->postJson("/api/conversations/{$conversation->id}/block", $block, ['Accept-Language' => $language])
        ->assertStatus(400)->assertJsonPath('message', $texts[1]);
})->with([
    'English, as before' => ['en', ['No unread messages found.', 'User is already blocked']],
    'Arabic' => ['ar', ['لا توجد رسائل غير مقروءة.', 'هذا الحساب محظور بالفعل.']],
]);
