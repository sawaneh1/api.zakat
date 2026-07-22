<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Defense-in-depth gate for the admin route group. Policies still enforce
 * per-resource rules; this blocks the whole admin surface for non-admins.
 */
class EnsureSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->isSuperAdmin()) {
            abort(403, 'This action requires administrator privileges.');
        }

        return $next($request);
    }
}
