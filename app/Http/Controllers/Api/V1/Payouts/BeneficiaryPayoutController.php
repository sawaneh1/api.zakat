<?php

namespace App\Http\Controllers\Api\V1\Payouts;

use App\Http\Controllers\Controller;
use App\Http\Requests\RequestPayoutRequest;
use App\Http\Requests\StorePayoutAccountRequest;
use App\Http\Resources\LedgerEntryResource;
use App\Http\Resources\PayoutAccountResource;
use App\Http\Resources\PayoutResource;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Services\Payouts\BeneficiaryQuery;
use App\Services\Payouts\Payee;
use App\Services\Payouts\PayoutAccountService;
use App\Services\Payouts\PayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Beneficiary side: seekers, mosque admins and org admins see the money owed
 * to them, register payout accounts and request payouts.
 */
class BeneficiaryPayoutController extends Controller
{
    public function __construct(
        private readonly BeneficiaryQuery $query,
        private readonly PayoutService $payouts,
        private readonly PayoutAccountService $accounts,
    ) {
    }

    /** GET /payouts/balances — every payee the user controls that has money or accounts. */
    public function balances(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $payees = array_filter(Payee::managedBy($user), function (Payee $payee) use ($user) {
            // Always show orgs and mosques; show the user themself only if they
            // are a seeker or already have money/accounts.
            return $payee->type !== Payee::USER
                || $user->role === User::ROLE_INDIVIDUAL_SEEKER
                || LedgerEntry::query()->where('payee_type', Payee::USER)->where('payee_id', $user->id)->exists()
                || PayoutAccount::query()->forPayee($payee)->exists();
        });

        return response()->json(['data' => array_values(array_map(fn (Payee $p) => $this->query->summary($p), $payees))]);
    }

    /** GET /payouts?payee_type=&payee_id= */
    public function index(Request $request): AnonymousResourceCollection
    {
        $payee = $this->payee($request);

        return PayoutResource::collection(
            Payout::query()->where('payee_type', $payee->type)->where('payee_id', $payee->id)
                ->with('account')->latest()->paginate(20)
        );
    }

    /** GET /payouts/ledger?payee_type=&payee_id= */
    public function ledger(Request $request): AnonymousResourceCollection
    {
        $payee = $this->payee($request);

        return LedgerEntryResource::collection(
            LedgerEntry::query()->where('payee_type', $payee->type)->where('payee_id', $payee->id)
                ->latest()->paginate(50)
        );
    }

    /** POST /payouts */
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

        return new PayoutResource($payout->load('account'));
    }

    /** POST /payout-accounts */
    public function storeAccount(StorePayoutAccountRequest $request): PayoutAccountResource
    {
        $data = $request->validated();

        return new PayoutAccountResource(
            $this->accounts->create(new Payee($data['payee_type'], $data['payee_id']), $data, $request->user())
        );
    }

    /** DELETE /payout-accounts/{account} */
    public function destroyAccount(Request $request, PayoutAccount $account): PayoutAccountResource
    {
        return new PayoutAccountResource($this->accounts->disable($account, $request->user()));
    }

    private function payee(Request $request): Payee
    {
        $data = $request->validate([
            'payee_type' => ['required', Rule::in(Payee::TYPES)],
            'payee_id' => ['required', 'uuid'],
        ]);
        $payee = new Payee($data['payee_type'], $data['payee_id']);

        abort_unless($payee->isManagedBy($request->user()), 403);

        return $payee;
    }
}
