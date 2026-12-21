<?php

// Another account's device answers 404: see DeviceSessionsTest.

it('requires a login for the signed-in devices routes', function (string $method, string $uri) {
    $this->json($method, $uri)->assertUnauthorized();
})->with([
    'list' => ['GET', '/api/auth/sessions'],
    'sign out one' => ['DELETE', '/api/auth/sessions/1'],
    'sign out others' => ['DELETE', '/api/auth/sessions'],
]);
