<?php

/*
 * The generated OpenAPI document at /docs/api.json. Tests run with APP_ENV=testing,
 * which is not "local", so access goes through the `viewApiDocs` gate.
 */

it('hides the docs outside the local environment by default', function () {
    config(['scramble.public' => false]);

    $this->get('/docs/api.json')->assertForbidden();
});

it('serves public docs that mark sanctum routes as needing the bearer token', function () {
    config(['scramble.public' => true]);

    $spec = $this->get('/docs/api.json')->assertOk()->json();

    expect($spec['components']['securitySchemes']['http']['scheme'])->toBe('bearer')
        ->and($spec['security'])->toBe([['http' => []]])
        ->and($spec['paths']['/auth/login']['post']['security'])->toBe([])
        ->and($spec['paths']['/auth/me']['get'])->not->toHaveKey('security')
        ->and($spec['paths']['/auth/login']['post']['tags'])->toBe(['Auth / Auth']);
});

it('marks an old URL as deprecated and points to its replacement', function () {
    config(['scramble.public' => true]);

    $spec = $this->get('/docs/api.json')->assertOk()->json();

    expect($spec['paths']['/current-user']['get']['deprecated'])->toBeTrue()
        ->and($spec['paths']['/current-user']['get']['description'])->toContain('/api/auth/me')
        ->and($spec['paths']['/auth/me']['get'])->not->toHaveKey('deprecated');
});
