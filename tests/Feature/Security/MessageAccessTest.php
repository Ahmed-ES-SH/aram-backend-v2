<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use Pusher\Pusher;

it('lets only the sender delete a message', function () {
    $this->mock(Pusher::class);
    [$sender, $receiver] = User::factory()->count(2)->create();
    $conversation = Conversation::create([
        'participant_one_type' => 'user', 'participant_one_id' => $sender->id,
        'participant_two_type' => 'user', 'participant_two_id' => $receiver->id,
    ]);
    $message = Message::create([
        'conversation_id' => $conversation->id, 'message' => 'hi', 'message_type' => 'text',
        'sender_type' => 'user', 'sender_id' => $sender->id,
        'receiver_type' => 'user', 'receiver_id' => $receiver->id,
    ]);

    actingAsAccount($receiver)
        ->deleteJson("/api/messages/{$message->id}", ['message_id' => $message->id])
        ->assertForbidden();
    expect(Message::find($message->id))->not->toBeNull();

    actingAsAccount($sender)
        ->deleteJson("/api/messages/{$message->id}", ['message_id' => $message->id])
        ->assertOk();
    expect(Message::find($message->id))->toBeNull();
});
