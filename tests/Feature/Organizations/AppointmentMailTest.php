<?php

use App\Mail\AppointmentCancelledMail;
use App\Mail\AppointmentRequestedMail;
use App\Mail\AppointmentResponseMail;
use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
});

it('queues the booking mail to the organization', function () {
    $organization = Organization::factory()->create();
    actingAsAccount(User::factory()->create());

    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'start_time' => now()->addDay()->format('Y-m-d').' 10:00',
        'is_paid' => 0,
    ])->assertCreated();

    Mail::assertQueued(AppointmentRequestedMail::class, fn (AppointmentRequestedMail $mail) => $mail->hasTo($organization->email)
        && $mail->appointment->is(Appointment::sole()));
});

it('queues the response mail to the user with the chosen status', function (string $status, string $subject) {
    $appointment = Appointment::factory()->create();
    actingAsAccount($appointment->organization);

    $this->postJson("/api/organizations/{$appointment->organization_id}/appointments/{$appointment->id}/response", ['status' => $status])
        ->assertOk();

    Mail::assertQueued(AppointmentResponseMail::class, fn (AppointmentResponseMail $mail) => $mail->hasTo($appointment->user->email)
        && $mail->build()->subject === $subject);
})->with([
    'confirmed' => ['confirmed', 'Your Appointment Has Been Confirmed'],
    'rejected' => ['rejected', 'Your Appointment Has Been Rejected'],
]);

it('queues the cancel mail to the organization when the user cancels', function () {
    $appointment = Appointment::factory()->create();
    actingAsAccount($appointment->user);

    $this->postJson("/api/appointments/{$appointment->id}/cancel")->assertOk();

    Mail::assertQueued(AppointmentCancelledMail::class, fn (AppointmentCancelledMail $mail) => $mail->hasTo($appointment->organization->email)
        && $mail->recipient_type === 'organization');
});
