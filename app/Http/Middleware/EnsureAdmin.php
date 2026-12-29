<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gate for the admin routes: the platform owner and country admins. What a
 * country admin can reach inside is limited by CountryScope and the policies.
 */
class EnsureAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        abort_unless($user instanceof User && $user->isAdmin(), 403, 'This action requires administrator privileges.');

        return $next($request);
    }
}
