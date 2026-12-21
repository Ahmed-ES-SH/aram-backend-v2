<?php

use App\Models\ServicePageContactMessage;
use App\Models\User;

it('keeps visitor messages off the public service page and shows them to admins', function () {
    $page = servicePage();
    ServicePageContactMessage::forceCreate([
        'name' => 'Sara', 'email' => 'sara@example.com', 'phone' => '0100', 'message' => 'Hi', 'service_page_id' => $page->id,
    ]);

    $this->getJson("/api/service-pages/{$page->id}")->assertOk()->assertJsonMissingPath('data.messages');

    actingAsAccount(User::factory()->create(['role' => 'admin']))
        ->getJson("/api/dashboard/service-pages/{$page->id}")
        ->assertOk()
        ->assertJsonPath('data.contact_messages.0.email', 'sara@example.com');
});
