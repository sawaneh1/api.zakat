<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\CreateCampaignRequest;
use App\Http\Requests\UpdateCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Models\Campaign;
use App\Services\CampaignService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignController extends Controller
{
    public function __construct(private readonly CampaignService $campaigns)
    {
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

    /** Public campaign detail. */
    public function show(Campaign $campaign): CampaignResource
    {
        return new CampaignResource($campaign);
    }

    public function store(CreateCampaignRequest $request): CampaignResource
    {
        $campaign = $this->campaigns->create($request->validated(), $request->user());

        return new CampaignResource($campaign);
    }

    public function update(UpdateCampaignRequest $request, Campaign $campaign): CampaignResource
    {
        $campaign = $this->campaigns->update($campaign, $request->validated());

        return new CampaignResource($campaign);
    }
}
