<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\InitiateDonationRequest;
use App\Http\Resources\DonationResource;
use App\Models\Donation;
use App\Services\DonationService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DonationController extends Controller
{
    public function __construct(private readonly DonationService $donations)
    {
    }

    /** No auth required — guests can donate. */
    public function initiate(InitiateDonationRequest $request): DonationResource
    {
        $donation = $this->donations->initiate($request->validated(), $request->user());

        return new DonationResource($donation->load('splits', 'organization'));
    }

    /** Payment provider webhook/callback. */
    public function confirm(Request $request, Donation $donation): DonationResource
    {
        $donation = $this->donations->confirm($donation, $request->input('reference'));

        return new DonationResource($donation);
    }

    /** Requires auth. */
    public function history(Request $request): AnonymousResourceCollection
    {
        $donations = $request->user()->donations()
            ->with('splits', 'organization')
            ->latest()
            ->paginate(20);

        return DonationResource::collection($donations);
    }

    /**
     * Accessible via a signed URL (guests) or by the authenticated owner.
     */
    public function receipt(Request $request, Donation $donation): DonationResource
    {
        $isOwner = $request->user() && $donation->user_id === $request->user()->id;

        abort_unless($request->hasValidSignature() || $isOwner, 403);

        return new DonationResource($donation->load('splits', 'organization'));
    }
}
