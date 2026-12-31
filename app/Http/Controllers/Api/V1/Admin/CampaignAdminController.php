<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\VerifyCampaignRequest;
use App\Http\Resources\CampaignResource;
use App\Http\Resources\CampaignReviewResource;
use App\Models\Campaign;
use App\Models\CampaignDocument;
use App\Support\VoiceNote;
use App\Services\CampaignApprovalService;
use App\Services\CampaignMessageService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CampaignAdminController extends Controller
{
    public function __construct(
        private readonly CampaignApprovalService $approvals,
        private readonly CampaignMessageService $messages,
    ) {
    }

    /** All campaigns regardless of status, optionally filtered. */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('moderate', Campaign::class);

        $campaigns = Campaign::query()
            ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
            ->when($request->filled('type'), fn ($q) => $q->where('type', $request->query('type')))
            ->withExists(['messages as has_unread' => fn ($q) => $q->unreadFrom(admin: false)])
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

        return $this->review($this->messages->ask($campaign, $request->user(), $data['message']));
    }

    /** Writes to the owner: a question that waits for an answer, or just a message. */
    public function message(Request $request, Campaign $campaign): CampaignReviewResource
    {
        $this->authorize('moderate', Campaign::class);
        $data = $request->validate([
            'body' => ['nullable', 'required_without:voice', 'string', 'min:2', 'max:1000'],
            'needs_answer' => ['required', 'boolean'],
            'document_type' => ['nullable', 'prohibited_unless:needs_answer,true', Rule::in(CampaignDocument::TYPES)],
        ] + VoiceNote::rules(), VoiceNote::messages());
        $body = $data['body'] ?? null;
        $voice = isset($data['voice']) ? ['file' => $data['voice'], 'seconds' => (int) $data['voice_seconds']] : null;

        return $this->review($data['needs_answer']
            ? $this->messages->ask($campaign, $request->user(), $body, $data['document_type'] ?? null, $voice)
            : $this->messages->tell($campaign, $request->user(), $body, $voice));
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
        return new CampaignReviewResource($campaign->load('documents', 'owner', 'mosque', 'checks.user', 'messages.document', 'messages.user'));
    }
}
