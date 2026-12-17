<?php

use App\Models\Offer;
use App\Models\Organization;
use App\Models\Promoter;
use App\Models\User;

it('refuses to add an offer for another organization', function () {
    [$caller, $target] = Organization::factory()->count(2)->create();

    actingAsAccount($caller)->postJson('/api/add-offer', ['organization_id' => $target->id])->assertForbidden();

    expect(Offer::count())->toBe(0);
});

it('shows a promoter profile only to its owner', function () {
    [$owner, $other] = User::factory()->count(2)->create();
    Promoter::forceCreate(['promoter_id' => $owner->id, 'promoter_type' => 'user', 'referral_code' => 'OWNER1']);

    actingAsAccount($other)->getJson("/api/get-promoter/{$owner->id}?type=user")->assertForbidden();
    actingAsAccount($owner)->getJson("/api/get-promoter/{$owner->id}?type=user")->assertOk();
});
