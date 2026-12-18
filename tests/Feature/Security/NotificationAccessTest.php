<?php

use App\Models\Notification;
use App\Models\User;
use Pusher\Pusher;

beforeEach(fn () => $this->mock(Pusher::class)->shouldReceive('trigger'));

function unreadNotificationFor(string $type, int $id): Notification
{
    return Notification::forceCreate([
        'content' => 'Hello', 'is_read' => 0,
        'recipient_type' => $type, 'recipient_id' => $id,
        'sender_type' => 'user', 'sender_id' => $id,
    ]);
}

it('sends a notification as the logged-in account, whatever sender the request names', function () {
    [$caller, $impersonated, $recipient] = User::factory()->count(3)->create();
    App\Models\Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $caller->id,
        'participant_two_type' => User::class, 'participant_two_id' => $recipient->id,
    ]);

    actingAsAccount($caller)->postJson('/api/send-notification', [
        'content' => 'Hello', 'recipient_id' => $recipient->id, 'recipient_type' => 'user',
        'sender_id' => $impersonated->id, 'sender_type' => 'user',
    ])->assertOk();

    expect(Notification::sole())->sender_id->toBe($caller->id)->sender_type->toBe('user');
});

it('refuses to list another account\'s notifications', function (string $route) {
    [$owner, $other] = User::factory()->count(2)->create();
    unreadNotificationFor('user', $owner->id);

    actingAsAccount($other)->getJson("/api/{$route}/{$owner->id}/user")->assertForbidden();
    actingAsAccount($owner)->getJson("/api/{$route}/{$owner->id}/user")->assertOk();
})->with(['notifications', 'last-ten-notifications']);

it('marks only the caller\'s own notifications as read', function () {
    [$owner, $other] = User::factory()->count(2)->create();
    $ownerNotice = unreadNotificationFor('user', $owner->id);
    // An organization can share the user's numeric id; its notifications must stay unread.
    $organizationNotice = unreadNotificationFor('organization', $owner->id);

    actingAsAccount($other)->postJson("/api/make-notifications-readed/{$owner->id}")->assertForbidden();
    actingAsAccount($owner)->postJson("/api/make-notifications-readed/{$owner->id}")->assertOk();

    expect($ownerNotice->fresh()->is_read)->toBeTruthy()
        ->and($organizationNotice->fresh()->is_read)->toBeFalsy();
});
