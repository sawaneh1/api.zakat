<?php

namespace App\Http\Controllers\Api\V1\Org;

use App\Http\Controllers\Controller;
use App\Http\Requests\AddCollectionPhotoRequest;
use App\Http\Requests\ConfirmCollectionOtpRequest;
use App\Http\Requests\ConfirmCollectionSignatureRequest;
use App\Http\Requests\TransitionCollectionRequest;
use App\Http\Resources\CollectionPhotoResource;
use App\Http\Resources\CollectionRequestResource;
use App\Models\CollectionRequest;
use App\Services\CollectionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Organization-scoped collection management. Org admins see and drive all of
 * their organization's collections; collectors see the ones assigned to them.
 * Super admins see everything.
 */
class CollectionOrgController extends Controller
{
    /** Statuses that require org-level authority (vs. collector field work). */
    private const MANAGE_ONLY = [
        CollectionRequest::STATUS_SCHEDULED,
        CollectionRequest::STATUS_RECEIVED,
        CollectionRequest::STATUS_VERIFIED,
        CollectionRequest::STATUS_DISTRIBUTED,
        CollectionRequest::STATUS_CANCELLED,
    ];

    public function __construct(private readonly CollectionService $collections)
    {
    }

    /** One collection, for the organization's staff (collectors: only their own jobs). */
    public function show(Request $request, CollectionRequest $collection): CollectionRequestResource
    {
        $user = $request->user();
        abort_unless(
            $user->administers($collection->country_code)
                || ($user->organization_id === $collection->organization_id
                    && ($user->isOrgAdmin() || ($user->isCollector() && $collection->assigned_collector_id === $user->id))),
            403
        );

        return new CollectionRequestResource($collection->load(['photos', 'organization', 'center', 'payer']));
    }

    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = CollectionRequest::query()->with(['photos', 'organization', 'center', 'payer'])->latest();

        if ($user->isAdmin()) {
            $query->when($request->filled('organization_id'),
                fn ($q) => $q->forOrganization($request->query('organization_id')));
        } else {
            abort_unless(
                $user->organization_id && ($user->isOrgAdmin() || $user->isCollector()),
                403
            );
            $query->forOrganization($user->organization_id);
            // Collectors only see the collections assigned to them.
            if ($user->isCollector()) {
                $query->where('assigned_collector_id', $user->id);
            }
        }

        $query->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')));

        return CollectionRequestResource::collection($query->paginate(30));
    }

    /** Advance a collection through its lifecycle. */
    public function transition(TransitionCollectionRequest $request, CollectionRequest $collection): CollectionRequestResource
    {
        $ability = in_array($request->input('status'), self::MANAGE_ONLY, true) ? 'manage' : 'fieldWork';
        $this->authorize($ability, $collection);

        $updated = $this->collections->transition(
            $collection,
            $request->input('status'),
            $request->validated(),
            $request->user(),
        );

        return new CollectionRequestResource($updated->load('photos'));
    }

    /** Attach an evidence photo (collector or org admin). */
    public function photo(AddCollectionPhotoRequest $request, CollectionRequest $collection): JsonResponse
    {
        $this->authorize('fieldWork', $collection);

        $photo = $this->collections->addPhoto(
            $collection,
            $request->input('url'),
            $request->input('caption'),
            $request->user(),
        );

        return (new CollectionPhotoResource($photo))->response()->setStatusCode(201);
    }

    /**
     * Issue a one-time code to the payer's phone. Returned in the body only
     * outside production (delivered by SMS in production).
     */
    public function requestOtp(Request $request, CollectionRequest $collection): JsonResponse
    {
        $this->authorize('fieldWork', $collection);

        $otp = $this->collections->issueOtp($collection, $request->user());

        return response()->json([
            'message' => 'Confirmation code issued to the payer.',
            'otp' => app()->environment('production') ? null : $otp,
        ]);
    }

    /** Confirm the payer's presence/consent with the OTP they received. */
    public function confirmOtp(ConfirmCollectionOtpRequest $request, CollectionRequest $collection): CollectionRequestResource
    {
        $this->authorize('fieldWork', $collection);

        $updated = $this->collections->confirmWithOtp($collection, $request->input('otp'), $request->user());

        return new CollectionRequestResource($updated);
    }

    /** Confirm by capturing the payer's signature. */
    public function confirmSignature(ConfirmCollectionSignatureRequest $request, CollectionRequest $collection): CollectionRequestResource
    {
        $this->authorize('fieldWork', $collection);

        $updated = $this->collections->confirmWithSignature($collection, $request->input('signature'), $request->user());

        return new CollectionRequestResource($updated);
    }
}
