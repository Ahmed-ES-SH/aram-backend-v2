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
        ->and($spec['paths']['/login']['post']['security'])->toBe([])
        ->and($spec['paths']['/current-user']['get'])->not->toHaveKey('security')
        ->and($spec['paths']['/login']['post']['tags'])->toBe(['Auth / Auth']);
});
