<?php

use App\Mail\NewsletterConfirmation;
use App\Mail\NewsletterMail;
use App\Models\Conversation;
use App\Models\ConversationBlock;
use App\Models\Member;
use App\Models\Newsletter;
use App\Models\Notification;
use App\Models\Organization;
use App\Models\OrganizationReview;
use App\Models\ServicePageContactMessage;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Mail;

function reviewFor(Organization $organization, int $stars): array
{
    return ['organization_id' => $organization->id, 'stars' => $stars, 'head_line' => 'Visit', 'content' => 'It went well.'];
}

describe('reviews (ORG-1)', function () {
    it('keeps one review per user and organization, so one user cannot move the rating alone', function () {
        $organization = Organization::factory()->create();
        $reviewer = User::factory()->create();
        OrganizationReview::factory()->create(['organization_id' => $organization->id, 'stars' => 5]);

        actingAsAccount($reviewer)->postJson('/api/organization-reviews', reviewFor($organization, 1))->assertCreated();
        foreach (range(1, 3) as $ignored) {
            actingAsAccount($reviewer)->postJson('/api/organization-reviews', reviewFor($organization, 1))->assertOk();
        }
        actingAsAccount($reviewer)->postJson('/api/organization-reviews', reviewFor($organization, 3))->assertOk();

        expect(OrganizationReview::where('user_id', $reviewer->id)->sole()->stars)->toBe(3)
            ->and($organization->fresh())->reviews_count->toBe(2)->rating->toEqual(4);
    });

    it('limits each account to ten reviews an hour', function () {
        $reviewer = User::factory()->create();

        foreach (range(1, 10) as $ignored) {
            actingAsAccount($reviewer)->postJson('/api/organization-reviews', reviewFor(Organization::factory()->create(), 4))->assertCreated();
        }

        actingAsAccount($reviewer)->postJson('/api/organization-reviews', reviewFor(Organization::factory()->create(), 4))->assertStatus(429);
    });
});

describe('notifications (MSG-1)', function () {
    beforeEach(fn () => Event::fake());

    it('refuses a notification inside a blocked conversation', function () {
        [$sender, $recipient] = User::factory()->count(2)->create();
        $conversation = chatBetween($sender, $recipient);
        ConversationBlock::forceCreate([
            'conversation_id' => $conversation->id,
            'blocker_type' => 'user', 'blocker_id' => $recipient->id,
            'blocked_type' => 'user', 'blocked_id' => $sender->id,
        ]);

        actingAsAccount($sender)->postJson('/api/notifications', [
            'content' => 'Hello', 'recipient_id' => $recipient->id, 'recipient_type' => 'user',
        ])->assertForbidden();

        expect(Notification::count())->toBe(0);
    });

    it('accepts a notification of 500 characters and refuses 501', function () {
        [$sender, $recipient] = User::factory()->count(2)->create();
        chatBetween($sender, $recipient);
        $notify = fn (string $content) => actingAsAccount($sender)->postJson('/api/notifications', [
            'content' => $content, 'recipient_id' => $recipient->id, 'recipient_type' => 'user',
        ]);

        $notify(str_repeat('a', 500))->assertOk();
        $notify(str_repeat('a', 501))->assertUnprocessable();
    });

    it('limits each account to twenty notifications a minute', function () {
        [$sender, $recipient] = User::factory()->count(2)->create();
        chatBetween($sender, $recipient);
        $notify = fn () => actingAsAccount($sender)->postJson('/api/notifications', [
            'content' => 'Hello', 'recipient_id' => $recipient->id, 'recipient_type' => 'user',
        ]);

        foreach (range(1, 20) as $ignored) {
            $notify()->assertOk();
        }
        $notify()->assertStatus(429);
    });

    it('refuses a conversation with an account that does not exist', function () {
        $caller = User::factory()->create();

        actingAsAccount($caller)->postJson('/api/conversations', [
            'participant_one_type' => 'user', 'participant_one_id' => $caller->id,
            'participant_two_type' => 'organization', 'participant_two_id' => 999999,
        ])->assertUnprocessable()->assertJsonValidationErrors('participant_two_id');

        expect(Conversation::count())->toBe(0);
    });
});

describe('public forms (MSG-2, SVC-4)', function () {
    it('limits the contact form to three messages a minute from one address', function () {
        $message = ['email' => 'guest@example.com', 'phone_number' => '0100000000', 'message' => 'Hello there'];

        foreach (range(1, 3) as $ignored) {
            $this->postJson('/api/contact-messages', $message)->assertCreated();
        }

        $this->postJson('/api/contact-messages', $message)->assertStatus(429);
    });

    it('ignores a status sent with the public service contact form', function () {
        $this->postJson('/api/service-messages', [
            'name' => 'Guest', 'email' => 'guest@example.com', 'phone' => '0100000000',
            'message' => 'Hello there', 'status' => 'completed', 'service_page_id' => servicePage()->id,
        ])->assertCreated();

        expect(ServicePageContactMessage::sole()->fresh()->status)->toBe('pending');
    });
});

describe('newsletter (CONT-1)', function () {
    beforeEach(fn () => Mail::fake());

    it('mails a confirmation link and gives the same answer for a new or existing address', function () {
        $this->postJson('/api/members', ['email' => 'reader@example.com'])->assertAccepted();
        $this->postJson('/api/members', ['email' => 'reader@example.com'])->assertAccepted();

        expect(Member::sole())->confirmed_at->toBeNull();
        Mail::assertQueued(NewsletterConfirmation::class, 2);
    });

    it('confirms a member only through the signed link', function () {
        $member = Member::create(['email' => 'reader@example.com']);
        $link = parse_url($member->confirmUrl());
        $path = $link['path'].'?'.$link['query'];

        $this->get(str_replace('signature=', 'signature=0', $path))->assertForbidden();
        expect($member->fresh()->confirmed_at)->toBeNull();

        $this->get($path)->assertRedirect();
        expect($member->fresh()->confirmed_at)->not->toBeNull();
    });

    it('sends newsletters only to confirmed members, each with an unsubscribe link', function () {
        $confirmed = Member::create(['email' => 'confirmed@example.com']);
        $confirmed->forceFill(['confirmed_at' => now()])->save();
        Member::create(['email' => 'unconfirmed@example.com']);
        $newsletter = Newsletter::create(['subject' => 'News']);

        actingAsAccount(User::factory()->create(['role' => 'admin']))->postJson("/api/dashboard/newsletters/{$newsletter->id}/send", [
            'emails' => ['confirmed@example.com', 'unconfirmed@example.com', 'stranger@example.com'],
        ])->assertOk()->assertJson(['sent' => 1, 'skipped' => 2]);

        Mail::assertQueued(NewsletterMail::class, 1);
        Mail::assertQueued(NewsletterMail::class, fn (NewsletterMail $mail) => $mail->hasTo('confirmed@example.com')
            && $mail->unsubscribeUrl === $confirmed->unsubscribeUrl());
    });

    it('removes the member through the unsubscribe link, by visit or one-click post', function () {
        $first = Member::create(['email' => 'first@example.com']);
        $second = Member::create(['email' => 'second@example.com']);
        $path = fn (Member $member) => parse_url($member->unsubscribeUrl(), PHP_URL_PATH).'?'.parse_url($member->unsubscribeUrl(), PHP_URL_QUERY);

        $this->get(parse_url($first->unsubscribeUrl(), PHP_URL_PATH))->assertForbidden();
        $this->get($path($first))->assertRedirect();
        $this->post($path($second))->assertRedirect();

        expect(Member::count())->toBe(0);
    });

    it('sends the links of a removed member to the frontend, but still refuses them unsigned (CONT-107)', function (string $link, string $result) {
        $member = Member::create(['email' => 'reader@example.com']);
        $url = parse_url($member->{$link}());
        $member->delete();

        $this->get($url['path'].'?'.$url['query'])->assertRedirectContains("newsletter={$result}");
        $this->get($url['path'])->assertForbidden();
    })->with([
        'unsubscribe' => ['unsubscribeUrl', 'unsubscribed'],
        'confirm' => ['confirmUrl', 'invalid'],
    ]);
});
