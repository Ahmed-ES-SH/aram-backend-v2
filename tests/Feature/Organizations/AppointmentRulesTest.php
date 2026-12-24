<?php

use App\Mail\AppointmentCancelledMail;
use App\Models\Appointment;
use App\Models\Notification;
use App\Models\Organization;
use Illuminate\Support\Facades\Mail;

/*
 * Regression tests for the appointment bugs in docs/INTEGRATION_BUGS_PLAN.md.
 */

beforeEach(function () {
    Mail::fake();
    // 10:10 in Oman.
    $this->travelTo('2026-12-28 06:10:00');
});

it('refuses to cancel an appointment that is no longer open', function (string $status, int $answer) {
    $appointment = Appointment::factory()->create(['status' => $status]);

    actingAsAccount($appointment->user)->postJson("/api/appointments/{$appointment->id}/cancel")->assertStatus($answer);
})->with([
    ['pending', 200], ['confirmed', 200], ['rejected', 409], ['cancelled_by_user', 409], ['cancelled_by_org', 409], ['done', 409],
]);

it('tells the user when the organization cancels', function () {
    $appointment = Appointment::factory()->create();

    actingAsAccount($appointment->organization)->postJson("/api/appointments/{$appointment->id}/cancel")->assertOk();

    expect($appointment->fresh()->status)->toBe('cancelled_by_org')
        ->and(Notification::sole()->only('recipient_type', 'recipient_id'))->toBe(['recipient_type' => 'user', 'recipient_id' => $appointment->user_id]);
    Mail::assertQueued(AppointmentCancelledMail::class, fn (AppointmentCancelledMail $mail) => $mail->hasTo($appointment->user->email));
});

// Regression: this answered 403 with a PHP error text, because a blocked time has no user.
it('answers 409 when an organization cancels a time it blocked', function () {
    $blocked = Appointment::factory()->create(['user_id' => null, 'status' => 'cancelled_by_org']);

    actingAsAccount($blocked->organization)->postJson("/api/appointments/{$blocked->id}/cancel")
        ->assertConflict()
        ->assertJsonPath('message.en', 'This appointment can no longer be cancelled.');
});

it('records when the organization answered', function (string $status, string $column) {
    $appointment = Appointment::factory()->create();

    actingAsAccount($appointment->organization)
        ->postJson("/api/organizations/{$appointment->organization_id}/appointments/{$appointment->id}/response", ['status' => $status])
        ->assertOk();

    expect($appointment->fresh()->only('confirmed_at', 'rejected_at'))->toEqual([
        'confirmed_at' => null, 'rejected_at' => null, $column => now(),
    ]);
})->with([['confirmed', 'confirmed_at'], ['rejected', 'rejected_at']]);

it('returns appointment times in one format', function () {
    $organization = Organization::factory()->create();
    $user = App\Models\User::factory()->create();

    actingAsAccount($user)->postJson("/api/organizations/{$organization->id}/appointments", ['start_time' => '2026-12-29 10:00'])
        ->assertJsonPath('data.appointment.start_time', '2026-12-29 10:00:00');
    actingAsAccount($user)->getJson("/api/accounts/user/{$user->id}/appointments")
        ->assertJsonPath('data.0.start_time', '2026-12-29 10:00:00');
});

it('lists only upcoming times that are held as booked', function () {
    $organization = Organization::factory()->create();
    $book = fn (string $time, string $status, bool $byUser = true) => Appointment::factory()->create([
        'organization_id' => $organization->id, 'status' => $status, 'start_time' => $time, 'end_time' => null,
        ...($byUser ? [] : ['user_id' => null]),
    ]);
    $book('2026-12-28 09:40:00', 'confirmed'); // ended at 10:10, now
    $book('2026-12-28 09:41:00', 'confirmed');
    $book('2026-12-29 11:00:00', 'cancelled_by_user');
    $book('2026-12-29 12:00:00', 'cancelled_by_org', byUser: false);
    $book('2026-12-29 13:00:00', 'pending');

    $days = $this->getJson("/api/organizations/{$organization->id}/booked-times")->assertOk()->assertJsonPath('data.count', 3)->json('data.data');

    expect(collect($days)->pluck('times.*.time', 'book_day')->all())->toBe(['2026-12-28' => ['09:41'], '2026-12-29' => ['12:00', '13:00']]);
});

it('offers only slots that can be booked', function () {
    $organization = Organization::factory()->create(['open_at' => '10:00', 'close_at' => '12:15']);
    Appointment::factory()->create([
        'organization_id' => $organization->id, 'status' => 'confirmed',
        'start_time' => '2026-12-28 11:00:00', 'end_time' => '2026-12-28 11:30:00',
    ]);

    // 10:00 has passed, 11:00 is booked, and a slot from 12:00 would end after closing.
    $this->getJson("/api/organizations/{$organization->id}/available-times")
        ->assertJsonPath('data', ['date' => '2026-12-28', 'available_times' => ['10:30', '11:30']]);
    $this->getJson("/api/organizations/{$organization->id}/all-times")->assertJsonPath('data.all_times', [
        ['time' => '10:00', 'status' => 'booked'], ['time' => '10:30', 'status' => 'available'],
        ['time' => '11:00', 'status' => 'booked'], ['time' => '11:30', 'status' => 'available'],
    ]);
});
