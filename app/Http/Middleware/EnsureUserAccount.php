<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * For routes that keep data per user in tables keyed by users.id. An organization token
 * would otherwise act as the user who shares its id.
 */
class EnsureUserAccount
{
    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->user() instanceof User) {
            return response()->json(['message' => 'Only user accounts can use this.'], 403);
        }

        return $next($request);
    }
}
