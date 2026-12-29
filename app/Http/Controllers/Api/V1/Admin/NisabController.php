<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateNisabRateRequest;
use App\Http\Resources\NisabRateResource;
use App\Models\NisabRate;
use App\Services\NisabService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class NisabController extends Controller
{
    public function __construct(private readonly NisabService $nisab)
    {
    }

    /** History + current + any pending_review rows. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('manage', NisabRate::class);

        $rates = NisabRate::query()
            ->when($request->filled('currency'), fn ($q) => $q->forCurrency(strtoupper($request->query('currency'))))
            ->latest('created_at')
            ->paginate(50);

        return NisabRateResource::collection($rates);
    }

    /** Manual entry: goes active immediately, supersedes the old active row. */
    public function store(CreateNisabRateRequest $request): JsonResponse
    {
        $rate = $this->nisab->createManual($request->validated(), $request->user());

        return (new NisabRateResource($rate))->response()->setStatusCode(201);
    }

    /** Approve a pending_review (auto-fetched) row -> makes it active. */
    public function approve(Request $request, NisabRate $nisab): NisabRateResource
    {
        $this->authorize('manage', NisabRate::class);

        return new NisabRateResource($this->nisab->approve($nisab, $request->user()));
    }

    /** Discard a pending_review row. */
    public function reject(Request $request, NisabRate $nisab): JsonResponse
    {
        $this->authorize('manage', NisabRate::class);

        $this->nisab->reject($nisab, $request->user());

        return response()->json(['message' => 'Nisab rate rejected.']);
    }
}
