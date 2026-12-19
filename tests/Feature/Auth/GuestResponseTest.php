<?php

/*
 * API routes answer guests with 401 JSON, whatever Accept header the client sends.
 */

it('answers a guest on a protected API route with 401 JSON', function (string $accept) {
    $this->get('/api/auth/me', ['Accept' => $accept])
        ->assertUnauthorized()
        ->assertJsonPath('message', 'Unauthenticated.');
})->with(['json' => 'application/json', 'browser' => 'text/html']);
