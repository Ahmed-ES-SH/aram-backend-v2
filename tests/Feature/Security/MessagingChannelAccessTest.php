<?php

use App\Events\Messaging\MessageSent;
use App\Events\Messaging\NotificationSent;
use App\Events\Messaging\UnreadMessageUpdated;
use App\Models\Conversation;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Event;

/*
 * The internal SMS key, who may join the live channels, and who may send a notification.
 */

function liveChatBetween(Model $one, Model $two): Conversation
{
    return Conversation::create([
        'participant_one_type' => $one::class, 'participant_one_id' => $one->id,
        'participant_two_type' => $two::class, 'participant_two_id' => $two->id,
    ]);
}

it('refuses internal SMS without the right key, and when no key is set', function () {
    config(['services.internal_sms.key' => null]);
    $this->postJson('/api/internal/send-sms', [])->assertUnauthorized();

    config(['services.internal_sms.key' => 'secret-key']);
    $this->postJson('/api/internal/send-sms', [])->assertUnauthorized();
    $this->postJson('/api/internal/send-sms', [], ['x-api-key' => 'wrong'])->assertUnauthorized();
    $this->postJson('/api/internal/send-sms', [], ['x-api-key' => 'secret-key'])->assertUnprocessable();
});

it('sends chat and notification events on private channels', function () {
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = liveChatBetween($one, $two);

    actingAsAccount($one)->postJson('/api/send-message', [
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $one->id, 'receiver_type' => 'user', 'receiver_id' => $two->id,
    ])->assertCreated();
    actingAsAccount($one)->postJson('/api/send-notification', [
        'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $two->id,
    ])->assertOk();

    Event::assertDispatched(MessageSent::class, fn ($event) => $event->broadcastOn()->name === "private-conversation.{$conversation->id}");
    Event::assertDispatched(UnreadMessageUpdated::class, fn ($event) => $event->broadcastOn()->name === "private-account.user.{$two->id}");
    Event::assertDispatched(NotificationSent::class, fn ($event) => $event->broadcastOn()->name === "private-notifications.user.{$two->id}");
});

it('signs a private channel only for its own participants', function (string $authUrl) {
    [$one, $two, $outsider] = User::factory()->count(3)->create();
    $organization = Organization::factory()->create();
    $conversation = liveChatBetween($one, $two);
    $orgChat = liveChatBetween($one, $organization);
    $join = fn (Model $account, string $channel) => actingAsAccount($account)
        ->postJson($authUrl, ['socket_id' => '1234.5678', 'channel_name' => $channel]);

    $join($one, "private-conversation.{$conversation->id}")->assertOk()->assertJsonStructure(['auth']);
    $join($outsider, "private-conversation.{$conversation->id}")->assertForbidden();
    $join($one, "private-notifications.user.{$one->id}")->assertOk();
    $join($outsider, "private-notifications.user.{$one->id}")->assertForbidden();
    $join($one, "private-account.user.{$one->id}")->assertOk();
    $join($outsider, "private-account.user.{$one->id}")->assertForbidden();

    // An organization signs in with its own token and owns the organization channels only.
    $join($organization, "private-conversation.{$orgChat->id}")->assertOk();
    $join($organization, "private-notifications.organization.{$organization->id}")->assertOk();
    $join($organization, "private-account.organization.{$organization->id}")->assertOk();
    $organization->forceFill(['id' => $one->id])->save();
    $join($organization->fresh(), "private-notifications.user.{$one->id}")->assertForbidden();

    $join($one, "private-account.admin.{$one->id}")->assertForbidden();
    $join($one, "private-notifications.user.{$one->id}x")->assertForbidden();
    $join($one, "private-conversation.{$conversation->id}x")->assertForbidden();
    $join($one, 'private-anything.1')->assertForbidden();
})->with([
    'current address' => '/api/broadcasting/auth',
    'deprecated Pusher address' => '/api/pusher/auth',
]);

it('refuses to sign a channel without a login', function () {
    $this->postJson('/api/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-notifications.user.1'])
        ->assertUnauthorized();
});

it('marks the old Pusher sign-in address as deprecated', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->postJson('/api/pusher/auth', ['socket_id' => '1234.5678', 'channel_name' => "private-account.user.{$user->id}"])
        ->assertOk()
        ->assertHeader('Deprecation', 'true')
        ->assertHeader('Link', '</api/broadcasting/auth>; rel="successor-version"');
});

it('lets an account notify only accounts it has a conversation with', function () {
    [$sender, $contact, $stranger] = User::factory()->count(3)->create();
    liveChatBetween($contact, $sender);
    $notify = fn (User $caller, User $recipient) => actingAsAccount($caller)->postJson('/api/send-notification', [
        'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $recipient->id,
    ]);

    $notify($sender, $stranger)->assertForbidden();
    $notify($sender, $contact)->assertOk();
    $notify(User::factory()->create(['role' => 'admin']), $stranger)->assertOk();

    expect(Notification::count())->toBe(2);
    Event::assertDispatchedTimes(NotificationSent::class, 2);
});
