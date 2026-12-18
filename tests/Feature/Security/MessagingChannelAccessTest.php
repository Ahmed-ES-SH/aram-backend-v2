<?php

use App\Models\Conversation;
use App\Models\Notification;
use App\Models\User;
use Pusher\Pusher;

/*
 * The internal SMS key, who may join the live Pusher channels, and who may send a notification.
 */

function liveChatBetween(User $one, User $two): Conversation
{
    return Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => User::class, 'participant_two_id' => $two->id,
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
    $channels = [];
    $this->mock(Pusher::class)->shouldReceive('trigger')->andReturnUsing(function ($channel) use (&$channels) {
        $channels[] = $channel;

        return new stdClass;
    });

    actingAsAccount($one)->postJson('/api/send-message', [
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $one->id, 'receiver_type' => 'user', 'receiver_id' => $two->id,
    ])->assertCreated();
    actingAsAccount($one)->postJson('/api/send-notification', [
        'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $two->id,
    ])->assertOk();

    expect($channels)->each->toStartWith('private-');
});

it('signs a private channel only for its own participants', function () {
    [$one, $two, $outsider] = User::factory()->count(3)->create();
    $conversation = liveChatBetween($one, $two);
    $this->mock(Pusher::class)->shouldReceive('authorizeChannel')->andReturn('{"auth":"signed"}');
    $join = fn (User $account, string $channel) => actingAsAccount($account)
        ->postJson('/api/pusher/auth', ['socket_id' => '1.2', 'channel_name' => $channel]);

    $join($one, "private-conversation.{$conversation->id}")->assertOk()->assertJsonPath('auth', 'signed');
    $join($outsider, "private-conversation.{$conversation->id}")->assertForbidden();
    $join($one, "private-notifications.user.{$one->id}")->assertOk();
    $join($outsider, "private-notifications.user.{$one->id}")->assertForbidden();
    $join($outsider, "private-account.user.{$one->id}")->assertForbidden();
    $join($one, 'private-anything.1')->assertForbidden();
});

it('lets an account notify only accounts it has a conversation with', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    [$sender, $contact, $stranger] = User::factory()->count(3)->create();
    liveChatBetween($contact, $sender);
    $notify = fn (User $caller, User $recipient) => actingAsAccount($caller)->postJson('/api/send-notification', [
        'content' => 'Hello', 'recipient_type' => 'user', 'recipient_id' => $recipient->id,
    ]);

    $notify($sender, $stranger)->assertForbidden();
    $notify($sender, $contact)->assertOk();
    $notify(User::factory()->create(['role' => 'admin']), $stranger)->assertOk();

    expect(Notification::count())->toBe(2);
});
