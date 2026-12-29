<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Services\CampaignApprovalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignAdminController extends Controller
{
    public function __construct(private readonly CampaignApprovalService $approvals)
    {
    }

    /** All campaigns regardless of status, optionally filtered. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('moderate', Campaign::class);

        $campaigns = Campaign::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->latest()
            ->paginate(20);

        return CampaignResource::collection($campaigns);
    }

    public function approve(Request $request, Campaign $campaign): CampaignResource
    {
        $this->authorize('moderate', Campaign::class);

        return new CampaignResource($this->approvals->approve($campaign, $request->user()));
    }

    public function reject(Request $request, Campaign $campaign): CampaignResource
    {
        $this->authorize('moderate', Campaign::class);

        return new CampaignResource($this->approvals->reject($campaign, $request->user()));
    }
}
