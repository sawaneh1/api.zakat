<?php

namespace App\Http\Controllers\Api\V1\Org;

use App\Http\Controllers\Controller;
use App\Http\Requests\RecordCashPaymentRequest;
use App\Http\Resources\CashPaymentResource;
use App\Models\CashPayment;
use App\Services\CashPaymentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Staff recording of in-person cash donations. Scoped: org staff see/record for
 * their own organization; super admins see everything.
 */
class CashPaymentController extends Controller
{
    public function __construct(private readonly CashPaymentService $cashPayments)
    {
    }

    /** Record cash received in person (creates a completed donation + receipt). */
    public function store(RecordCashPaymentRequest $request): JsonResponse
    {
        $cash = $this->cashPayments->record($request->validated(), $request->user());

        return (new CashPaymentResource($cash))->response()->setStatusCode(201);
    }

    /** List recorded cash payments (scoped to the staff member's organization). */
    public function index(Request $request): AnonymousResourceCollection
    {
        $user = $request->user();
        $query = CashPayment::query()->with('donation')->latest();

        if ($user->isSuperAdmin()) {
            $query->when($request->filled('organization_id'),
                fn ($q) => $q->where('organization_id', $request->query('organization_id')));
        } else {
            abort_unless($user->organization_id && ($user->isOrgAdmin() || $user->isCollector()), 403);
            $query->where('organization_id', $user->organization_id);
        }

        return CashPaymentResource::collection($query->paginate(30));
    }
}
