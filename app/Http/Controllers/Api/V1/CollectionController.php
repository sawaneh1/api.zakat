<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateCollectionRequestRequest;
use App\Http\Resources\CollectionRequestResource;
use App\Models\CollectionRequest;
use App\Services\CollectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Payer-facing in-kind collection endpoints. Guests are supported; a request
 * returns a `reference` (usable as a QR payload) for tracking and confirmation.
 */
class CollectionController extends Controller
{
    public function __construct(private readonly CollectionService $collections)
    {
    }

    /** Request a pickup or declare a self-delivery. No auth required. */
    public function store(CreateCollectionRequestRequest $request): JsonResponse
    {
        $collection = $this->collections->create($request->validated(), $request->user());

        return (new CollectionRequestResource($collection))->response()->setStatusCode(201);
    }

    /** Track a collection by its reference (the QR/reference number). */
    public function track(CollectionRequest $collection): CollectionRequestResource
    {
        return new CollectionRequestResource($collection->load('photos'));
    }

    /**
     * The payer confirms the collected goods. Registered payers must be the
     * owner; guests confirm using their (secret) reference.
     */
    public function confirm(Request $request, CollectionRequest $collection): CollectionRequestResource
    {
        if ($collection->user_id !== null) {
            abort_unless($request->user() && $request->user()->id === $collection->user_id, 403);
        }

        $this->collections->confirmByPayer($collection, $request->user());

        return new CollectionRequestResource($collection->refresh());
    }
}
