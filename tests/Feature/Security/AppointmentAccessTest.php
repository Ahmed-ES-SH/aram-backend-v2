<?php

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Pusher\Pusher;

beforeEach(function () {
    Mail::fake();
    // Pusher is a third-party API; keep tests off the network.
    $this->mock(Pusher::class)->shouldReceive('trigger');
});

it('requires a login for appointment changes', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    'book' => ['POST', '/api/organizations/1/appointments'],
    'block times' => ['POST', '/api/pending-appointments/1'],
    'respond' => ['POST', '/api/organizations/1/appointments/1/response'],
    'list' => ['GET', '/api/appointments/user/1'],
    'cancel' => ['POST', '/api/cancel-appointment'],
    'delete' => ['DELETE', '/api/delete-appointment'],
]);

it('books for the logged-in user, ignoring a user_id in the body', function () {
    $organization = Organization::factory()->create();
    $caller = User::factory()->create();
    $someoneElse = User::factory()->create();
    actingAsAccount($caller);

    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'user_id' => $someoneElse->id,
        'start_time' => now()->addDay()->format('Y-m-d').' 10:00',
        'is_paid' => 0,
    ])->assertCreated();

    expect(Appointment::sole()->user_id)->toBe($caller->id);
});

it('does not let an organization account book', function () {
    $organization = Organization::factory()->create();
    actingAsAccount(Organization::factory()->create());

    $this->postJson("/api/organizations/{$organization->id}/appointments", [
        'start_time' => now()->addDay()->format('Y-m-d').' 10:00',
        'is_paid' => 0,
    ])->assertForbidden();
});

it('lets only the booked organization respond', function () {
    $appointment = Appointment::factory()->create();
    $uri = "/api/organizations/{$appointment->organization_id}/appointments/{$appointment->id}/response";

    actingAsAccount(Organization::factory()->create());
    $this->postJson($uri, ['status' => 'confirmed'])->assertForbidden();

    actingAsAccount($appointment->organization);
    $this->postJson($uri, ['status' => 'confirmed'])->assertOk();
    expect($appointment->fresh()->status)->toBe('confirmed');
});

it('blocks times only for the organization in the URL', function () {
    $owner = Organization::factory()->create();
    $other = Organization::factory()->create();
    $slot = ['start_time' => now()->addDay()->format('Y-m-d 11:00:00'), 'end_time' => now()->addDay()->format('Y-m-d 12:00:00')];

    actingAsAccount($other);
    $this->postJson("/api/pending-appointments/{$owner->id}", ['appointments' => [$slot]])->assertForbidden();

    actingAsAccount($owner);
    $this->postJson("/api/pending-appointments/{$owner->id}", [
        'appointments' => [$slot + ['organization_id' => $other->id]],
    ])->assertOk();
    expect(Appointment::sole()->organization_id)->toBe($owner->id);
});

it('lets only a party cancel an appointment', function () {
    $appointment = Appointment::factory()->create();

    actingAsAccount(User::factory()->create());
    $this->postJson('/api/cancel-appointment', [
        'appointment_id' => $appointment->id,
        'cancler_id' => $appointment->user_id,
        'cancler_type' => 'user',
    ])->assertForbidden();
    expect($appointment->fresh()->status)->toBe('pending');

    actingAsAccount($appointment->user);
    $this->postJson('/api/cancel-appointment', ['appointment_id' => $appointment->id])->assertOk();
    expect($appointment->fresh()->status)->toBe('cancelled_by_user');
});

it('lets only a party delete a past appointment', function () {
    $appointment = Appointment::factory()->create(['status' => 'cancelled_by_user']);

    actingAsAccount(User::factory()->create());
    $this->deleteJson('/api/delete-appointment', [
        'appointment_id' => $appointment->id,
        'deleter_id' => $appointment->user_id,
        'deleter_type' => 'user',
    ])->assertForbidden();

    actingAsAccount($appointment->organization);
    $this->deleteJson('/api/delete-appointment', ['appointment_id' => $appointment->id])->assertOk();
    expect(Appointment::find($appointment->id))->toBeNull();
});

it('shows an appointment list only to its owner or an admin', function (string $caller, int $status) {
    $appointment = Appointment::factory()->create();
    actingAsAccount(match ($caller) {
        'owner' => $appointment->user,
        'admin' => User::factory()->create(['role' => 'admin']),
        default => User::factory()->create(),
    });

    $this->getJson("/api/appointments/user/{$appointment->user_id}")->assertStatus($status);
})->with([
    'another user' => ['stranger', 403],
    'the owner' => ['owner', 200],
    'an admin' => ['admin', 200],
]);
