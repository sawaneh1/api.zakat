<?php

namespace App\Http\Controllers\Api\V1\Collector;

use App\Http\Controllers\Controller;
use App\Http\Resources\CollectionRequestResource;
use App\Models\CollectionRequest;
use App\Services\CollectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * The collector's own dedicated surface (mobile app): their assigned jobs and a
 * personal performance summary.
 */
class CollectorAssignmentController extends Controller
{
    public function __construct(private readonly CollectorService $collectors)
    {
    }

    /** Collections assigned to the authenticated collector. Optional ?status=. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $this->collector($request);

        $assignments = CollectionRequest::query()
            ->with('photos')
            ->where('assigned_collector_id', $user->id)
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->latest()
            ->paginate(30);

        return CollectionRequestResource::collection($assignments);
    }

    /** The authenticated collector's performance summary. */
    public function summary(Request $request): JsonResponse
    {
        $user = $this->collector($request);

        return response()->json(['data' => $this->collectors->performance($user)]);
    }

    private function collector(Request $request): \App\Models\User
    {
        $user = $request->user();
        abort_unless($user->isCollector(), Response::HTTP_FORBIDDEN);

        return $user;
    }
}
