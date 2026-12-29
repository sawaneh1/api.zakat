<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestPayoutRequest;
use App\Http\Resources\DonationResource;
use App\Http\Resources\LedgerEntryResource;
use App\Http\Resources\PayoutAccountResource;
use App\Http\Resources\PayoutResource;
use App\Models\Donation;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Services\DonationService;
use App\Services\Payouts\BeneficiaryQuery;
use App\Services\Payouts\Payee;
use App\Services\Payouts\PayoutAccountService;
use App\Services\Payouts\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/** Super-admin money controls: verify accounts, approve payouts, refunds. */
class PayoutAdminController extends Controller
{
    public function __construct(
        private readonly PayoutService $payouts,
        private readonly PayoutAccountService $accounts,
        private readonly BeneficiaryQuery $query,
        private readonly DonationService $donations,
    ) {
    }

    /** GET /admin/beneficiaries — every payee with its balance. */
    public function beneficiaries(): JsonResponse
    {
        return response()->json(['data' => $this->query->all()]);
    }

    /** GET /admin/beneficiaries/{type}/{id} */
    public function beneficiary(Request $request, string $type, string $id): JsonResponse
    {
        abort_unless(in_array($type, Payee::TYPES, true), 404);
        abort_unless((new Payee($type, $id))->isManagedBy($request->user()), 404);

        return response()->json(['data' => $this->query->summary(new Payee($type, $id))]);
    }

    /** GET /admin/ledger?payee_type=&payee_id= */
    public function ledger(Request $request): AnonymousResourceCollection
    {
        $data = $request->validate([
            'payee_type' => ['nullable', Rule::in(Payee::TYPES)],
            'payee_id' => ['nullable', 'uuid'],
        ]);

        return LedgerEntryResource::collection(
            LedgerEntry::query()
                ->when($data['payee_type'] ?? null, fn ($q, $t) => $q->where('payee_type', $t))
                ->when($data['payee_id'] ?? null, fn ($q, $id) => $q->where('payee_id', $id))
                ->latest()->paginate(50)
        );
    }

    /** GET /admin/payout-accounts?status= */
    public function accounts(Request $request): AnonymousResourceCollection
    {
        return PayoutAccountResource::collection(
            PayoutAccount::query()
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
                ->latest()->paginate(20)
        );
    }

    /** POST /admin/payout-accounts — e.g. the Council's own account. */
    public function storeAccount(\App\Http\Requests\StorePayoutAccountRequest $request): PayoutAccountResource
    {
        $data = $request->validated();

        return new PayoutAccountResource(
            $this->accounts->create(new Payee($data['payee_type'], $data['payee_id']), $data, $request->user())
        );
    }

    public function verifyAccount(Request $request, PayoutAccount $account): PayoutAccountResource
    {
        return new PayoutAccountResource($this->accounts->verify($account, $request->user()));
    }

    public function rejectAccount(Request $request, PayoutAccount $account): PayoutAccountResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new PayoutAccountResource($this->accounts->reject($account, $request->user(), $data['reason']));
    }

    /** GET /admin/payouts?status= */
    public function index(Request $request): AnonymousResourceCollection
    {
        return PayoutResource::collection(
            Payout::query()
                ->when($request->filled('status'), fn ($q) => $q->where('status', $request->query('status')))
                ->with(['account', 'requester', 'approver'])
                ->latest()->paginate(20)
        );
    }

    /** POST /admin/payouts — request on a payee's behalf (still needs a second admin). */
    public function store(RequestPayoutRequest $request): PayoutResource
    {
        $data = $request->validated();
        $payout = $this->payouts->request(
            new Payee($data['payee_type'], $data['payee_id']),
            bcadd((string) $data['amount'], '0', 2),
            $request->user(),
            $data['payout_account_id'] ?? null,
            $data['notes'] ?? null,
        );

        return new PayoutResource($payout->load(['account', 'requester']));
    }

    public function approve(Request $request, Payout $payout): PayoutResource
    {
        return new PayoutResource($this->payouts->approve($payout, $request->user())->load(['account', 'requester', 'approver']));
    }

    public function reject(Request $request, Payout $payout): PayoutResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new PayoutResource($this->payouts->reject($payout, $request->user(), $data['reason'])->load('account'));
    }

    public function markTransferred(Request $request, Payout $payout): PayoutResource
    {
        $data = $request->validate(['reference' => ['required', 'string', 'max:255']]);

        return new PayoutResource($this->payouts->markTransferred($payout, $request->user(), $data['reference'])->load('account'));
    }

    public function refresh(Payout $payout): PayoutResource
    {
        return new PayoutResource($this->payouts->refresh($payout)->load('account'));
    }

    /** POST /admin/donations/{donation}/refund */
    public function refund(Request $request, Donation $donation): DonationResource
    {
        $data = $request->validate(['reason' => ['required', 'string', 'max:500']]);

        return new DonationResource($this->donations->refund($donation, $data['reason'], $request->user()));
    }
}
