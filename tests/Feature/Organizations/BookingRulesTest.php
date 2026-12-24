<?php

use App\Models\Appointment;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    Mail::fake();
});

function requestBooking(Organization $organization, array $body): TestResponse
{
    return actingAsAccount(User::factory()->create())
        ->postJson("/api/organizations/{$organization->id}/appointments", $body);
}

it('saves a direct booking as unpaid whatever is_paid says', function () {
    $organization = Organization::factory()->create();

    requestBooking($organization, ['start_time' => now()->addDay()->format('Y-m-d').' 10:00', 'is_paid' => 1])
        ->assertCreated()
        ->assertJsonPath('data.appointment.is_paid', false);

    expect(Appointment::sole()->is_paid)->toBeFalsy();
});

it('refuses a booking while the organization is not taking any', function () {
    $organization = Organization::factory()->create(['booking_status' => false]);

    requestBooking($organization, ['start_time' => now()->addDay()->format('Y-m-d').' 10:00'])->assertUnprocessable();

    expect(Appointment::count())->toBe(0);
});

it('reads the booking time as a clock time in Oman', function (string $time, int $status) {
    // 06:00 UTC is 10:00 in Oman.
    $this->travelTo('2026-12-28 06:00:00');

    requestBooking(Organization::factory()->create(), ['start_time' => "2026-12-28 {$time}"])->assertStatus($status);
})->with([
    'just passed in Oman, still ahead in UTC' => ['09:59', 422],
    'just ahead in Oman' => ['10:01', 201],
]);
