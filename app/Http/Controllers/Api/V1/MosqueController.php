<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterMosqueRequest;
use App\Http\Resources\MosqueResource;
use App\Models\Mosque;
use App\Services\MosqueService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MosqueController extends Controller
{
    public function __construct(private readonly MosqueService $mosques)
    {
    }

    /** Public list of verified mosques. */
    public function index(): AnonymousResourceCollection
    {
        return MosqueResource::collection(
            Mosque::query()->verified()->latest()->paginate(20)
        );
    }

    public function show(Mosque $mosque): MosqueResource
    {
        $viewer = auth('sanctum')->user();
        abort_unless(
            $mosque->verification_status === Mosque::STATUS_VERIFIED
                || ($viewer && ($viewer->administers($mosque->country_code) || $viewer->id === $mosque->user_id)),
            404
        );

        return new MosqueResource($mosque);
    }

    public function store(RegisterMosqueRequest $request): MosqueResource
    {
        $mosque = $this->mosques->register($request->validated(), $request->user());

        return new MosqueResource($mosque);
    }
}
