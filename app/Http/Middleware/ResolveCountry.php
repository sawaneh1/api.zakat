<?php

namespace App\Http\Middleware;

use App\Models\Country;
use App\Models\User;
use App\Support\CurrentCountry;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Decides which country a request may touch, before any record is loaded.
 *
 *   signed-in user   → their own country, whatever the X-Country header says
 *   platform owner   → the X-Country header, or all countries without it
 *   guest            → the X-Country header, or the default country
 */
class ResolveCountry
{
    /**
     * Reached by an unguessable id, reference or signature rather than by
     * browsing, and possibly from a link opened in another country.
     */
    private const UNLIMITED = [
        'donations.confirm', 'donations.receipt', 'webhooks.*',
        'collections.track', 'collections.confirm', 'verification.verify', 'countries.*',
    ];

    public function __construct(private readonly CurrentCountry $current)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        $this->current->set($this->resolve($request));

        return $next($request);
    }

    /** Long-running workers must not carry a country over to the next request. */
    public function terminate(): void
    {
        $this->current->set(null);
    }

    private function resolve(Request $request): ?string
    {
        if ($request->routeIs(...self::UNLIMITED)) {
            return null;
        }

        $user = $request->user();
        if ($user instanceof User && ! $user->isSuperAdmin()) {
            return $user->country_code;
        }

        $asked = strtoupper(trim((string) $request->header('X-Country')));
        if ($asked === '') {
            return $user ? null : (string) config('zakat.default_country', 'GM');
        }

        $country = Country::query()->find($asked);
        abort_if(! $country || (! $user && $country->status === Country::STATUS_PAUSED), 422, 'MyZakat is not available in that country.');

        return $country->code;
    }
}
