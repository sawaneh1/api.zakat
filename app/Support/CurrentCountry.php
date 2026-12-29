<?php

namespace App\Support;

use App\Exceptions\DomainException;
use App\Models\Country;

/**
 * The country this request is limited to. Set by the ResolveCountry middleware
 * and read by CountryScope, which applies it to every query.
 *
 * Null means "not limited": the platform owner looking at all countries, a
 * payment webhook, or a scheduled job.
 */
class CurrentCountry
{
    private ?string $code = null;

    public function set(?string $code): void
    {
        $this->code = $code;
    }

    public function code(): ?string
    {
        return $this->code;
    }

    public function codeOrDefault(): string
    {
        return $this->code ?? (string) config('zakat.default_country', 'GM');
    }

    /**
     * Where something new belongs. The platform owner looks at every country at
     * once unless they pick one, so guessing here would file it in the wrong place.
     */
    public function forNewRecord(): string
    {
        if ($this->code === null && auth()->user()?->isSuperAdmin() && Country::query()->count() > 1) {
            throw new DomainException('Choose a country first.');
        }

        return $this->codeOrDefault();
    }

    public function country(): Country
    {
        return Country::query()->findOrFail($this->codeOrDefault());
    }
}
