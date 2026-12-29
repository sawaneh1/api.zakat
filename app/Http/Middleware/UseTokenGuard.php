<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Makes $request->user() read the bearer token on EVERY API route.
 *
 * Guest-friendly routes (calculate, donate, in-kind requests) have no
 * auth:sanctum middleware, so without this they fall back to the session guard
 * and silently treat signed-in people as guests. It never blocks a guest.
 */
class UseTokenGuard
{
    public function handle(Request $request, Closure $next): Response
    {
        Auth::shouldUse('sanctum');

        return $next($request);
    }
}
