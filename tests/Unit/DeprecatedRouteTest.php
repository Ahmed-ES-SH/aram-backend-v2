<?php

use App\Providers\ApiDocsServiceProvider;

it('reads the replacement URL from a route\'s deprecated middleware', function (array $middleware, ?string $successor) {
    expect(ApiDocsServiceProvider::successorOf($middleware))->toBe($successor);
})->with([
    'deprecated alias' => [['api', 'throttle:login', 'deprecated:/api/auth/login'], '/api/auth/login'],
    'current route' => [['api', 'auth:sanctum'], null],
]);
