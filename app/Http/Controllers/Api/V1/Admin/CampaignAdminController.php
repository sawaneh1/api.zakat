<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Services\CampaignApprovalService;
use Illuminate\Http\Request;

class CampaignAdminController extends Controller
{
    public function __construct(private readonly CampaignApprovalService $approvals)
    {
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
