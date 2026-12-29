<?php

namespace App\Models\Concerns;

use App\Support\CurrentCountry;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Hides every row that belongs to another country. */
class CountryScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $code = app(CurrentCountry::class)->code();

        if ($code !== null) {
            $builder->where($model->qualifyColumn('country_code'), $code);
        }
    }
}
