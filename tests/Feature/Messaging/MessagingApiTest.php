<?php

use App\Models\ContactMessage;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\User;
use Pusher\Pusher;

/*
 * The Messaging REST routes: notifications, conversations, messages, the contact form and SMS.
 */

function messagingAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('sends, lists and marks notifications as read', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    [$sender, $recipient] = User::factory()->count(2)->create();
    Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $sender->id,
        'participant_two_type' => User::class, 'participant_two_id' => $recipient->id,
    ]);

    actingAsAccount($sender)->postJson('/api/notifications', [
        'recipient_type' => 'user', 'recipient_id' => $recipient->id, 'content' => 'Hello',
    ])->assertOk()->assertJsonPath('data.sender_id', $sender->id);

    actingAsAccount($recipient)->getJson("/api/accounts/user/{$recipient->id}/notifications")
        ->assertOk()->assertJsonPath('data.0.sender.name', $sender->name);
    actingAsAccount($recipient)->getJson("/api/accounts/user/{$recipient->id}/notifications/latest")
        ->assertOk()->assertJsonCount(1, 'data');
    actingAsAccount($sender)->getJson("/api/accounts/user/{$recipient->id}/notifications")->assertForbidden();

    actingAsAccount($recipient)->postJson('/api/notifications/read-all')->assertOk();
    actingAsAccount($recipient)->postJson('/api/notifications/read-all')->assertNotFound();
    expect(Notification::first()->is_read)->toBeTruthy();
});

it('sends one notification to many accounts from the dashboard', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    $recipients = User::factory()->count(2)->create();

    messagingAdmin()->postJson('/api/dashboard/notifications/bulk', [
        'recipient_type' => 'user', 'user_ids' => $recipients->pluck('id')->all(), 'content' => 'News',
    ])->assertOk()->assertJsonCount(2, 'data');

    messagingAdmin()->postJson('/api/dashboard/notifications/bulk', [
        'recipient_type' => 'user', 'user_ids' => [999999], 'content' => 'News',
    ])->assertUnprocessable();
});

it('starts, lists, shows and opens a conversation', function () {
    [$one, $two] = User::factory()->count(2)->create();

    $id = actingAsAccount($one)->postJson('/api/conversations', [
        'participant_one_type' => 'user', 'participant_one_id' => $one->id,
        'participant_two_type' => 'user', 'participant_two_id' => $two->id,
    ])->assertCreated()->json('data.id');

    actingAsAccount($one)->getJson('/api/conversations')->assertOk()->assertJsonPath('data.0.participant.id', $two->id);
    actingAsAccount($two)->getJson("/api/conversations/{$id}")->assertOk()->assertJsonPath('data.participant.id', $one->id);
    actingAsAccount(User::factory()->create())->getJson("/api/conversations/{$id}")->assertNotFound();

    actingAsAccount($one)->putJson('/api/conversations/active', ['conversation_id' => $id])->assertOk();
    actingAsAccount($one)->deleteJson('/api/conversations/active')->assertOk();
});

it('blocks and unblocks a user in a conversation', function () {
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => User::class, 'participant_two_id' => $two->id,
    ]);

    actingAsAccount($one)->postJson("/api/conversations/{$conversation->id}/block", ['blocked_user' => $two->id])->assertOk();
    actingAsAccount($one)->deleteJson("/api/conversations/{$conversation->id}/block", ['blocked_user' => $two->id])->assertOk();
    actingAsAccount(User::factory()->create())
        ->postJson("/api/conversations/{$conversation->id}/block", ['blocked_user' => $two->id])->assertForbidden();
});

it('sends, reads and deletes messages', function () {
    $this->mock(Pusher::class)->shouldReceive('trigger');
    [$one, $two] = User::factory()->count(2)->create();
    $conversation = Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $one->id,
        'participant_two_type' => User::class, 'participant_two_id' => $two->id,
    ]);

    $id = actingAsAccount($one)->postJson('/api/messages', [
        'conversation_id' => $conversation->id, 'message' => 'Hi', 'message_type' => 'text',
    ])->assertCreated()->assertJsonPath('data.receiver_id', $two->id)->json('data.id');

    actingAsAccount($two)->postJson("/api/conversations/{$conversation->id}/read")->assertOk()->assertJsonPath('updated_count', 1);
    actingAsAccount($one)->deleteJson("/api/messages/{$id}")->assertOk();
    expect(Message::count())->toBe(0);
});

it('takes contact-form messages and lets admins manage them', function () {
    $id = $this->postJson('/api/contact-messages', [
        'email' => 'visitor@example.com', 'phone_number' => '96890000000', 'message' => 'Hello',
    ])->assertCreated()->json('data.id');

    messagingAdmin()->getJson('/api/dashboard/contact-messages')->assertOk()->assertJsonPath('data.0.id', $id);
    messagingAdmin()->getJson("/api/dashboard/contact-messages/{$id}")->assertOk();
    messagingAdmin()->putJson("/api/dashboard/contact-messages/{$id}", ['status' => 'under_review'])
        ->assertOk()->assertJsonPath('data.status', 'under_review');
    messagingAdmin()->deleteJson("/api/dashboard/contact-messages/{$id}")->assertOk();
    expect(ContactMessage::count())->toBe(0);

    actingAsAccount(User::factory()->create())->getJson('/api/dashboard/contact-messages')->assertForbidden();
});

it('keeps the old Messaging addresses working as deprecated aliases', function () {
    $user = User::factory()->create();

    actingAsAccount($user)->getJson('/api/user/'.$user->id.'/conversations')
        ->assertNotFound()->assertHeader('Deprecation', 'true');
    $this->postJson('/api/add-contact-message', ['email' => 'a@example.com', 'phone_number' => '1', 'message' => 'Hi'])
        ->assertCreated()->assertHeader('Deprecation', 'true');
});
