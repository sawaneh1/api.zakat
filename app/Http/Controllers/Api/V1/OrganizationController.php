<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\RegisterOrganizationRequest;
use App\Http\Requests\UpdateOrganizationRequest;
use App\Http\Resources\OrganizationResource;
use App\Http\Resources\OrganizationSummaryResource;
use App\Models\Organization;
use App\Services\OrganizationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class OrganizationController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations)
    {
    }

    /** Public directory of active organizations. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $organizations = Organization::query()
            ->active()
            ->when($request->filled('service'), fn ($q) => $q->whereJsonContains('services', $request->query('service')))
            ->when($request->filled('area'), fn ($q) => $q->whereJsonContains('areas_served', $request->query('area')))
            ->orderByDesc('is_default_recipient')
            ->orderBy('name')
            ->paginate(20);

        return OrganizationSummaryResource::collection($organizations);
    }

    /** Public organization profile (by slug) with its active collection centers. */
    public function show(Organization $organization): OrganizationResource
    {
        abort_unless($organization->status === Organization::STATUS_ACTIVE, 404);

        $organization->load(['centers' => fn ($q) => $q->active()]);

        return new OrganizationResource($organization);
    }

    /** Register a new organization (goes to pending; creator becomes org_admin). */
    /**
     * GET /org/organization — the caller's own organization in ANY status
     * (pending/suspended too), with every centre including inactive ones.
     */
    public function mine(Request $request): OrganizationResource
    {
        $organization = Organization::query()->findOrFail($request->user()->organization_id ?? abort(404));

        return new OrganizationResource($organization->load('centers')->loadCount(['centers', 'members']));
    }

    public function store(RegisterOrganizationRequest $request): JsonResponse
    {
        $organization = $this->organizations->register($request->validated(), $request->user());

        return (new OrganizationResource($organization))->response()->setStatusCode(201);
    }

    /** Edit an organization profile (org_admin owner or super_admin). */
    public function update(UpdateOrganizationRequest $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->organizations->update($organization, $request->validated()));
    }
}
