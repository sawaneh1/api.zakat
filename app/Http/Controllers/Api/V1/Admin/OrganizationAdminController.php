<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OrganizationResource;
use App\Models\Organization;
use App\Services\OrganizationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Super-admin oversight of every organization across the platform.
 */
class OrganizationAdminController extends Controller
{
    public function __construct(private readonly OrganizationService $organizations)
    {
    }

    /** All organizations (any status). Optional ?status= filter. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $organizations = Organization::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->latest()
            ->paginate(30);

        // Full profile (contact, description, verification) — admins vet with it.
        return OrganizationResource::collection($organizations->through(fn ($org) => $org->loadCount(['centers', 'members'])));
    }

    /** GET /admin/organizations/{organization} — any status, with centres. */
    public function show(Organization $organization): OrganizationResource
    {
        return new OrganizationResource($organization->load('centers')->loadCount(['centers', 'members']));
    }

    private function reason(Request $request): ?string
    {
        return $request->validate(['reason' => ['nullable', 'string', 'max:500']])['reason'] ?? null;
    }

    public function approve(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->organizations->approve($organization, $request->user(), $this->reason($request)));
    }

    public function reject(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->organizations->reject($organization, $request->user(), $this->reason($request)));
    }

    public function suspend(Request $request, Organization $organization): OrganizationResource
    {
        return new OrganizationResource($this->organizations->suspend($organization, $request->user(), $this->reason($request)));
    }
}
