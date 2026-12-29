<?php

namespace App\Models\Concerns;

use App\Exceptions\DomainException;
use App\Models\Country;
use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Ties a record to one country for life: queries are limited to the current
 * country, new records inherit it from what they belong to, and nothing can be
 * created across a border or moved over one.
 */
trait BelongsToCountry
{
    public static function bootBelongsToCountry(): void
    {
        static::addGlobalScope(new CountryScope);

        static::creating(function (Model $model) {
            $parent = $model->parentCountryCode();
            $current = app(CurrentCountry::class);
            $model->country_code ??= $parent ?? $current->forNewRecord();

            if (($parent !== null && $parent !== $model->country_code)
                || ($current->code() !== null && $current->code() !== $model->country_code)) {
                throw new DomainException('These records belong to different countries.');
            }
        });

        static::updating(function (Model $model) {
            if ($model->isDirty('country_code')) {
                throw new LogicException('A record cannot be moved to another country.');
            }
        });
    }

    public function initializeBelongsToCountry(): void
    {
        $this->mergeFillable(['country_code']);
    }

    /** The country of the record this one hangs off, if there is one. */
    public function parentCountryCode(): ?string
    {
        return null;
    }

    public function country(): BelongsTo
    {
        return $this->belongsTo(Country::class, 'country_code', 'code');
    }

    /** Ignores the current country. Only for checks that span the platform. */
    public static function acrossCountries(): Builder
    {
        return static::query()->withoutGlobalScope(CountryScope::class);
    }

    protected static function countryOf(string $model, ?string $id): ?string
    {
        return $id ? $model::acrossCountries()->whereKey($id)->value('country_code') : null;
    }
}
