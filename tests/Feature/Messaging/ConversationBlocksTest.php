<?php

use App\Models\Conversation;
use App\Models\ConversationBlock;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Event;

beforeEach(fn () => Event::fake());

function userOrganizationChat(User $user, Organization $organization): Conversation
{
    return Conversation::create([
        'participant_one_type' => User::class, 'participant_one_id' => $user->id,
        'participant_two_type' => Organization::class, 'participant_two_id' => $organization->id,
    ]);
}

it('lets an organization block a user and stores both sides with their types', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $conversation = userOrganizationChat($user, $organization);

    actingAsAccount($organization)->postJson("/api/conversations/{$conversation->id}/block")->assertOk();

    expect(ConversationBlock::sole())
        ->blocker_type->toBe('organization')->blocker_id->toBe($organization->id)
        ->blocked_type->toBe('user')->blocked_id->toBe($user->id);

    actingAsAccount($organization)->postJson("/api/conversations/{$conversation->id}/block")->assertStatus(400);
    actingAsAccount($organization)->deleteJson("/api/conversations/{$conversation->id}/block")->assertOk();
    expect(ConversationBlock::count())->toBe(0);
});

it('refuses a block from a user who only shares the organization\'s id', function () {
    $namesake = User::factory()->create(['id' => 9002]);
    $organization = Organization::factory()->create(['id' => $namesake->id]);
    $conversation = userOrganizationChat(User::factory()->create(), $organization);

    actingAsAccount($namesake)->postJson("/api/conversations/{$conversation->id}/block")->assertForbidden();

    expect(ConversationBlock::count())->toBe(0);
});

it('refuses a blocked_user that is not the other participant', function () {
    $user = User::factory()->create();
    $conversation = userOrganizationChat($user, Organization::factory()->create());

    actingAsAccount($user)->postJson("/api/conversations/{$conversation->id}/block", ['blocked_user' => $user->id])
        ->assertStatus(422);
});

it('stops messages both ways once either side blocks, and shows who blocked', function () {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $conversation = userOrganizationChat($user, $organization);
    $send = fn ($account) => actingAsAccount($account)->postJson('/api/messages', [
        'conversation_id' => $conversation->id, 'message' => 'Hi', 'message_type' => 'text',
    ]);

    $send($user)->assertCreated();
    actingAsAccount($user)->postJson("/api/conversations/{$conversation->id}/block")->assertOk();

    $send($user)->assertForbidden();
    $send($organization)->assertForbidden();
    actingAsAccount($user)->getJson("/api/conversations/{$conversation->id}")
        ->assertJsonPath('data.blocked', ['by_me' => true, 'by_other' => false]);
    actingAsAccount($organization)->getJson("/api/conversations/{$conversation->id}")
        ->assertJsonPath('data.blocked', ['by_me' => false, 'by_other' => true]);
});

it('shows the other participant online only when seen in the last five minutes', function (int $minutesAgo, bool $online) {
    $user = User::factory()->create();
    $organization = Organization::factory()->create();
    $organization->forceFill(['last_seen_at' => now()->subMinutes($minutesAgo)])->save();
    $conversation = userOrganizationChat($user, $organization);

    actingAsAccount($user)->getJson("/api/conversations/{$conversation->id}")
        ->assertJsonPath('data.participant.is_online', $online);
})->with(['4 minutes ago' => [4, true], '6 minutes ago' => [6, false]]);
