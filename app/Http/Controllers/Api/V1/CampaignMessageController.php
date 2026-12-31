<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReplyToReviewRequest;
use App\Http\Resources\CampaignReviewResource;
use App\Models\Campaign;
use App\Models\CampaignMessage;
use App\Services\AuditLogger;
use App\Services\CampaignMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CampaignMessageController extends Controller
{
    public function __construct(private readonly CampaignMessageService $messages, private readonly AuditLogger $audit)
    {
    }

    public function store(ReplyToReviewRequest $request, Campaign $campaign): JsonResponse
    {
        $updated = $this->messages->reply(
            $campaign,
            $request->user(),
            $request->safe()->only(['body', 'type', 'reply_to_id']),
            $request->file('file'),
            $request->voice(),
        );

        return (new CampaignReviewResource($updated->load('documents', 'messages.document')))->response()->setStatusCode(201);
    }

    /** Plays a voice message to the owner or an admin. Every admin view is recorded. */
    public function voice(Request $request, Campaign $campaign, CampaignMessage $message): StreamedResponse
    {
        $this->authorize('viewReview', $campaign);
        $disk = Storage::disk(CampaignMessageService::DISK);
        abort_unless($message->voice_path && $disk->exists($message->voice_path), 404);

        if ($request->user()->id !== $campaign->owner_id) {
            $this->audit->log('campaign.voice_played', $campaign, new: ['message_id' => $message->id], actor: $request->user());
        }

        return $disk->response($message->voice_path, null, [
            'Content-Type' => $message->voice_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** Used by both sides: marks what the other one wrote as seen. */
    public function read(Request $request, Campaign $campaign): Response
    {
        $this->authorize('viewReview', $campaign);
        $this->messages->markRead($campaign, $request->user());

        return response()->noContent();
    }
}
