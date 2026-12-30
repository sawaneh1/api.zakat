<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\CampaignReviewResource;
use App\Models\Campaign;
use App\Services\CampaignApprovalService;
use App\Services\CampaignService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignController extends Controller
{
    public function __construct(
        private readonly CampaignService $campaigns,
        private readonly CampaignApprovalService $approvals,
    ) {
    }

    /** Public list of active campaigns. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $campaigns = Campaign::query()
            ->active()
            ->when($request->filled('category'), fn ($q) => $q->where('category', $request->query('category')))
            ->when($request->boolean('accepts_zakat'), fn ($q) => $q->acceptsZakat())
            ->when($request->filled('mosque_id'), fn ($q) => $q->where('mosque_id', $request->query('mosque_id')))
            ->latest()
            ->paginate(20);

        return CampaignResource::collection($campaigns);
    }

    /**
     * Public detail once approved. Before that only the owner and admins can
     * open it; everyone else gets a 404 so its existence is not revealed.
     */
    public function show(Request $request, Campaign $campaign): CampaignResource
    {
        $canReview = $request->user()?->can('viewReview', $campaign) ?? false;
        abort_unless($campaign->isPublic() || $canReview, 404);

        return $canReview
            ? new CampaignReviewResource($campaign->load('documents', 'messages.document'))
            : new CampaignResource($campaign);
    }

    /** The signed-in person's own requests, whatever their status. */
    public function mine(Request $request): AnonymousResourceCollection
    {
        return CampaignReviewResource::collection(
            Campaign::query()->where('owner_id', $request->user()->id)->with('documents')
                ->withExists(['messages as has_unread' => fn ($q) => $q->unreadFrom(admin: true)])->latest()->paginate(20)
        );
    }

    /** The owner answered the reviewer's question; put it back in the queue. */
    public function resubmit(Request $request, Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('manageDocuments', $campaign);

        return new CampaignReviewResource($this->approvals->resubmit($campaign, $request->user())->load('documents', 'messages.document'));
    }

    public function store(CreateCampaignRequest $request): CampaignResource
    {
        $campaign = $this->campaigns->create($request->validated(), $request->user());

        return new CampaignResource($campaign);
    }

    public function update(UpdateCampaignRequest $request, Campaign $campaign): CampaignResource
    {
        $campaign = $this->campaigns->update($campaign, $request->validated(), $request->user());

        return new CampaignResource($campaign);
    }
}
