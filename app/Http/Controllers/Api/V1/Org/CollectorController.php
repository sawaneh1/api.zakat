<?php

namespace App\Http\Controllers\Api\V1\Org;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterCollectorRequest;
use App\Http\Resources\UserResource;
use App\Models\Organization;
use App\Models\User;
use App\Services\CollectorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Symfony\Component\HttpFoundation\Response;

/**
 * Org-admin management of an organization's collectors. Scoped to the acting
 * admin's organization; super admins may target any org via organization_id.
 */
class CollectorController extends Controller
{
    public function __construct(private readonly CollectorService $collectors)
    {
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $orgId = $this->resolveOrgId($request, $request->query('organization_id'));

        $collectors = User::query()
            ->where('role', User::ROLE_COLLECTOR)
            ->where('organization_id', $orgId)
            ->latest()
            ->paginate(30);

        return UserResource::collection($collectors);
    }

    public function store(RegisterCollectorRequest $request): JsonResponse
    {
        $orgId = $this->resolveOrgId($request, $request->input('organization_id'));
        $organization = Organization::query()->findOrFail($orgId);

        $collector = $this->collectors->register($request->validated(), $organization, $request->user());

        return (new UserResource($collector))->response()->setStatusCode(201);
    }

    public function show(Request $request, User $collector): JsonResponse
    {
        $this->authorizeCollector($request, $collector);

        return (new UserResource($collector))
            ->additional(['performance' => $this->collectors->performance($collector)])
            ->response();
    }

    public function destroy(Request $request, User $collector): JsonResponse
    {
        $this->authorizeCollector($request, $collector);

        $this->collectors->deactivate($collector, $request->user());

        return response()->json(['message' => 'Collector deactivated.']);
    }

    /** Resolve which organization the acting user is operating on. */
    private function resolveOrgId(Request $request, ?string $requested): string
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            abort_if(! $requested, Response::HTTP_UNPROCESSABLE_ENTITY, 'organization_id is required.');

            // Scoped lookup: an organization in another country is not found.
            return Organization::query()->findOrFail($requested)->id;
        }

        abort_unless($user->isOrgAdmin() && $user->organization_id, Response::HTTP_FORBIDDEN);

        return $user->organization_id;
    }

    private function authorizeCollector(Request $request, User $collector): void
    {
        $user = $request->user();

        abort_unless(
            $collector->role === User::ROLE_COLLECTOR
            && ($user->administers($collector->country_code) || ($user->isOrgAdmin() && $user->organization_id === $collector->organization_id)),
            Response::HTTP_FORBIDDEN
        );
    }
}
