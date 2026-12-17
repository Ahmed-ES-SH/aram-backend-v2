<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Marks an old URL that is kept only while the frontend moves to its replacement.
 *
 * Usage: ->middleware('deprecated:/api/auth/login'). The response gets the
 * `Deprecation: true` and `Link: <new URL>; rel="successor-version"` headers, and
 * ApiDocsServiceProvider marks the route as deprecated in the API docs.
 */
class DeprecatedRoute
{
    public const ALIAS = 'deprecated';

    public function handle(Request $request, Closure $next, string $successor): Response
    {
        $response = $next($request);

        $response->headers->set('Deprecation', 'true');
        $response->headers->set('Link', "<{$successor}>; rel=\"successor-version\"");

        return $response;
    }
}
