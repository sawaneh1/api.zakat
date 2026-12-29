<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreCollectionCenterRequest;
use App\Http\Requests\UpdateCollectionCenterRequest;
use App\Http\Resources\CollectionCenterResource;
use App\Models\CollectionCenter;
use App\Models\Organization;
use App\Services\CollectionCenterService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CollectionCenterController extends Controller
{
    public function __construct(private readonly CollectionCenterService $centers)
    {
    }

    /** Public: active collection centers for an active organization (by slug). */
    public function index(Organization $organization): AnonymousResourceCollection
    {
        abort_unless($organization->status === Organization::STATUS_ACTIVE, 404);

        return CollectionCenterResource::collection($organization->centers()->active()->get());
    }

    /** org_admin (or super_admin) adds a center to their organization. */
    public function store(StoreCollectionCenterRequest $request, Organization $organization): JsonResponse
    {
        $center = $this->centers->create($organization, $request->validated());

        return (new CollectionCenterResource($center))->response()->setStatusCode(201);
    }

    public function update(UpdateCollectionCenterRequest $request, CollectionCenter $center): CollectionCenterResource
    {
        return new CollectionCenterResource($this->centers->update($center, $request->validated()));
    }

    public function destroy(CollectionCenter $center): JsonResponse
    {
        $this->authorize('manageCenters', $center->organization);

        $this->centers->delete($center);

        return response()->json(['message' => 'Collection center deleted.']);
    }
}
