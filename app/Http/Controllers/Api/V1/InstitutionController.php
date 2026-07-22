<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\InstitutionResource;
use App\Models\Institution;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class InstitutionController extends Controller
{
    /** Public list of institutional recipients (e.g. the Council). */
    public function index(): AnonymousResourceCollection
    {
        return InstitutionResource::collection(
            Institution::query()->orderByDesc('is_default_zakat_recipient')->get()
        );
    }
}
