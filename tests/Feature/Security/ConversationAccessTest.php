<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Pusher\Pusher;

function conversationBetween(User $one, User $two): Conversation
{
    return Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => User::class, 'participant_two_id' => $two->id,
    ]);
}

it('refuses to start a conversation the caller is not part of', function () {
    [$caller, $first, $second] = User::factory()->count(3)->create();

    actingAsAccount($caller)->postJson('/api/start-conversation', [
        'participant_one_type' => 'user', 'participant_one_id' => $first->id,
        'participant_two_type' => 'user', 'participant_two_id' => $second->id,
    ])->assertForbidden();
    expect(Conversation::count())->toBe(0);

    actingAsAccount($caller)->postJson('/api/start-conversation', [
        'participant_one_type' => 'user', 'participant_one_id' => $caller->id,
        'participant_two_type' => 'user', 'participant_two_id' => $second->id,
    ])->assertCreated();
});

it('refuses to open a conversation as another participant', function () {
    [$one, $two, $outsider] = User::factory()->count(3)->create();
    $conversation = conversationBetween($one, $two);

    actingAsAccount($outsider)->getJson('/api/conversation/show?'.http_build_query([
        'conversation_id' => $conversation->id, 'participant_type' => 'user', 'participant_id' => $one->id,
    ]))->assertForbidden();
});

it('refuses to list another account\'s conversations', function () {
    [$one, $two, $outsider] = User::factory()->count(3)->create();
    conversationBetween($one, $two);

    actingAsAccount($outsider)->getJson("/api/user/{$one->id}/conversations?".http_build_query([
        'participant_type' => 'user', 'participant_id' => $one->id,
    ]))->assertForbidden();
});

it('refuses to post into a conversation the caller is not part of', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    [$one, $two, $outsider] = User::factory()->count(3)->create();
    $conversation = conversationBetween($one, $two);
    $message = fn (User $sender) => [
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id,
        'receiver_type' => 'user', 'receiver_id' => $two->id,
    ];

    actingAsAccount($outsider)->postJson('/api/send-message', $message($one))->assertForbidden();
    expect(Message::count())->toBe(0);

    actingAsAccount($one)->postJson('/api/send-message', $message($one))->assertCreated();
});
