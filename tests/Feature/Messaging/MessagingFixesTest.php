<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Pusher\Pusher;

/*
 * Regression tests for bugs fixed in the Messaging cleanup.
 */

function chatBetween(User $one, User $two): Conversation
{
    return Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => User::class, 'participant_two_id' => $two->id,
    ]);
}

it('deletes the message named in the address', function () {
    $this->mock(Pusher::class);
    [$sender, $receiver] = User::factory()->count(2)->create();
    $message = Message::create([
        'conversation_id' => chatBetween($sender, $receiver)->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id, 'receiver_type' => 'user', 'receiver_id' => $receiver->id,
    ]);

    actingAsAccount($sender)->deleteJson("/api/messages/{$message->id}")->assertOk();

    expect(Message::find($message->id))->toBeNull();
});
