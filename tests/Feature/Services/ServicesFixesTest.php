<?php

use App\Models\PendingServiceOrderFile;
use App\Models\ServiceCategory;
use App\Models\ServicePageContactMessage;
use App\Models\ServiceTracking;
use App\Models\User;
use Illuminate\Support\Facades\File;

/*
 * Regression tests for the Services bugs fixed in Phase 9.
 */

function servicesAdmin(): Tests\TestCase
{
    return actingAsAccount(User::factory()->create(['role' => 'admin']));
}

it('lists active service pages instead of answering 500', function () {
    servicePage();

    $this->getJson('/api/service-pages')->assertOk()->assertJsonCount(1, 'data');
});
