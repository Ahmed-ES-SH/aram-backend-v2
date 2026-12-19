<?php

use App\Models\Conversation;
use App\Models\Message;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

/*
 * Chat and notification lists run a fixed number of queries, and chat history comes in pages.
 */

function chatWithMessages(User $me, User|Organization $other, int $messages, int $unread = 0): Conversation
{
    $conversation = Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $me->id,
        'participant_two_type' => $other::class, 'participant_two_id' => $other->id,
    ]);
    $type = $other instanceof Organization ? 'organization' : 'user';
    for ($i = 0; $i < $messages; $i++) {
        Message::create([
            'conversation_id' => $conversation->id, 'message' => "m{$i}", 'message_type' => 'text',
            'is_read' => $i >= $unread, 'sender_type' => $type, 'sender_id' => $other->id,
            'receiver_type' => 'user', 'receiver_id' => $me->id,
        ]);
    }

    return $conversation;
}

function queriesFor(callable $request): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $request();
    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('lists conversations with the same number of queries however many there are', function () {
    $me = User::factory()->create();
    chatWithMessages($me, User::factory()->create(), 3, 2);
    chatWithMessages($me, Organization::factory()->create(), 1, 1);

    $few = queriesFor(fn () => actingAsAccount($me)->getJson('/api/conversations')->assertOk());

    foreach (User::factory()->count(5)->create() as $other) {
        chatWithMessages($me, $other, 2, 1);
    }
    $many = queriesFor(fn () => actingAsAccount($me)->getJson('/api/conversations')->assertOk()->assertJsonCount(7, 'data'));

    expect($many)->toBe($few);
    expect(collect(actingAsAccount($me)->getJson('/api/conversations')->json('data'))->sum('unread_count'))->toBe(8);
});

it('lists notifications with the same number of queries however many there are', function () {
    $me = User::factory()->create();
    $senders = [User::factory()->create(), Organization::factory()->create()];
    $notify = function (int $count) use ($me, $senders) {
        for ($i = 0; $i < $count; $i++) {
            $sender = $senders[$i % 2];
            Notification::create([
                'content' => 'x', 'is_read' => 0, 'recipient_type' => 'user', 'recipient_id' => $me->id,
                'sender_type' => $sender instanceof Organization ? 'organization' : 'user', 'sender_id' => $sender->id,
            ]);
        }
    };
    $url = "/api/accounts/user/{$me->id}/notifications";

    $notify(2);
    $few = queriesFor(fn () => actingAsAccount($me)->getJson($url)->assertOk());
    $notify(20);
    $many = queriesFor(fn () => actingAsAccount($me)->getJson($url)->assertOk());

    expect($many)->toBe($few);
    $names = collect(actingAsAccount($me)->getJson($url)->json('data'))->pluck('sender.name')->unique()->sort()->values()->all();
    expect($names)->toBe(collect([$senders[0]->name, $senders[1]->title])->sort()->values()->all());
});

it('shows the newest fifty messages and pages through older ones', function () {
    $me = User::factory()->create();
    $conversation = chatWithMessages($me, User::factory()->create(), 120);
    $ids = Message::orderBy('id')->pluck('id');

    $show = actingAsAccount($me)->getJson("/api/conversations/{$conversation->id}")->assertOk()
        ->assertJsonCount(50, 'data.messages')->assertJsonPath('data.has_more_messages', true);
    expect(collect($show->json('data.messages'))->pluck('id')->all())->toBe($ids->slice(70)->values()->all());

    $older = actingAsAccount($me)->getJson("/api/conversations/{$conversation->id}/messages?before_id={$ids[70]}")
        ->assertOk()->assertJsonPath('has_more', true);
    expect(collect($older->json('data'))->pluck('id')->all())->toBe($ids->slice(20, 50)->values()->all());

    actingAsAccount($me)->getJson("/api/conversations/{$conversation->id}/messages?before_id={$ids[20]}")
        ->assertOk()->assertJsonCount(20, 'data')->assertJsonPath('has_more', false);
});

it('keeps the message pages to participants and checks the page size', function () {
    $me = User::factory()->create();
    $conversation = chatWithMessages($me, User::factory()->create(), 1);

    actingAsAccount(User::factory()->create())->getJson("/api/conversations/{$conversation->id}/messages")->assertForbidden();
    actingAsAccount($me)->getJson("/api/conversations/{$conversation->id}/messages?limit=101")->assertUnprocessable();
});

it('refuses a bulk notification when any recipient does not exist, and saves nothing', function () {
    Event::fake();
    $recipients = User::factory()->count(2)->create();

    actingAsAccount(User::factory()->create(['role' => 'admin']))->postJson('/api/dashboard/notifications/bulk', [
        'recipient_type' => 'user', 'user_ids' => [...$recipients->pluck('id')->all(), 999999], 'content' => 'News',
    ])->assertUnprocessable();

    expect(Notification::count())->toBe(0);
});
