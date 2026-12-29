<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\CountryResource;
use App\Models\Country;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CountryController extends Controller
{
    /** Countries people can choose from. */
    public function index(): AnonymousResourceCollection
    {
        return CountryResource::collection(
            Country::query()->where('status', Country::STATUS_OPEN)->orderBy('name')->get()
        );
    }
}
