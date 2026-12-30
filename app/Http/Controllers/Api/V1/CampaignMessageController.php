<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\ReplyToReviewRequest;
use App\Http\Resources\CampaignReviewResource;
use App\Models\Campaign;
use App\Services\CampaignMessageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class CampaignMessageController extends Controller
{
    public function __construct(private readonly CampaignMessageService $messages)
    {
    }

    public function store(ReplyToReviewRequest $request, Campaign $campaign): JsonResponse
    {
        $updated = $this->messages->reply(
            $campaign,
            $request->user(),
            $request->safe()->only(['body', 'type', 'reply_to_id']),
            $request->file('file'),
        );

        return (new CampaignReviewResource($updated->load('documents', 'messages.document')))->response()->setStatusCode(201);
    }

    /** Used by both sides: marks what the other one wrote as seen. */
    public function read(Request $request, Campaign $campaign): Response
    {
        $this->authorize('viewReview', $campaign);
        $this->messages->markRead($campaign, $request->user());

        return response()->noContent();
    }
}
