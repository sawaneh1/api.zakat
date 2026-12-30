<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UploadCampaignDocumentRequest;
use App\Http\Resources\CampaignReviewResource;
use App\Models\Campaign;
use App\Models\CampaignDocument;
use App\Services\AuditLogger;
use App\Services\CampaignDocumentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignDocumentController extends Controller
{
    public function __construct(
        private readonly CampaignDocumentService $documents,
        private readonly AuditLogger $audit,
    ) {
    }

    public function store(UploadCampaignDocumentRequest $request, Campaign $campaign): JsonResponse
    {
        $this->documents->add($campaign, $request->file('file'), $request->validated('type'), $request->user());

        return (new CampaignReviewResource($campaign->fresh(['documents', 'messages.document'])))->response()->setStatusCode(201);
    }

    /** Streams the file to the owner or an admin. Every admin view is recorded. */
    public function show(Request $request, Campaign $campaign, CampaignDocument $document): StreamedResponse
    {
        $this->authorize('viewReview', $campaign);
        abort_unless(Storage::disk(CampaignDocument::DISK)->exists($document->path), 404);

        if ($request->user()->id !== $campaign->owner_id) {
            $this->audit->log('campaign.document_viewed', $campaign, new: ['document_id' => $document->id], actor: $request->user());
        }

        return Storage::disk(CampaignDocument::DISK)->response($document->path, $document->original_name, [
            'Content-Type' => $document->mime_type,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function destroy(Request $request, Campaign $campaign, CampaignDocument $document): CampaignReviewResource
    {
        $this->authorize('manageDocuments', $campaign);
        $this->documents->remove($campaign, $document, $request->user());

        return new CampaignReviewResource($campaign->fresh(['documents', 'messages.document']));
    }
}
