<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\CampaignReviewResource;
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

    /** Everything a reviewer needs: contact, documents and history. */
    public function show(Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('moderate', Campaign::class);

        return $this->review($campaign);
    }

    public function verify(VerifyCampaignRequest $request, Campaign $campaign): CampaignReviewResource
    {
        return $this->review($this->approvals->verify($campaign, $request->user(), $request->validated()));
    }

    public function requestInfo(Request $request, Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('moderate', Campaign::class);
        $data = $request->validate(['message' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->review($this->approvals->requestInfo($campaign, $request->user(), $data['message']));
    }

    public function approve(Request $request, Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('moderate', Campaign::class);

        return $this->review($this->approvals->approve($campaign, $request->user()));
    }

    public function reject(Request $request, Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('moderate', Campaign::class);
        $data = $request->validate(['reason' => ['required', 'string', 'min:5', 'max:500']]);

        return $this->review($this->approvals->reject($campaign, $request->user(), $data['reason']));
    }

    private function review(Campaign $campaign): CampaignReviewResource
    {
        return new CampaignReviewResource($campaign->load('documents', 'owner', 'mosque', 'checks.user'));
    }
}
