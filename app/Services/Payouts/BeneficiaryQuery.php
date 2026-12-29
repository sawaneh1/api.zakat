<?php

namespace App\Services\Payouts;

use App\Http\Resources\PayoutAccountResource;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Models\PayoutAccount;
use Illuminate\Support\Facades\DB;

/** Read model: balances + accounts per payee, for beneficiary and admin screens. */
class BeneficiaryQuery
{
    public function __construct(private readonly LedgerService $ledger)
    {
    }

    /** @return array<string, mixed> */
    public function summary(Payee $payee): array
    {
        $currency = $payee->currency();

        $totals = LedgerEntry::query()
            ->where('payee_type', $payee->type)->where('payee_id', $payee->id)->where('currency', $currency)
            ->selectRaw("COALESCE(SUM(CASE WHEN type IN ('donation','refund') THEN amount ELSE 0 END),0) AS received")
            ->selectRaw("COALESCE(-SUM(CASE WHEN type IN ('payout','payout_reversal') THEN amount ELSE 0 END),0) AS paid_or_reserved")
            ->first();

        $inFlight = Payout::query()
            ->where('payee_type', $payee->type)->where('payee_id', $payee->id)
            ->whereIn('status', [Payout::STATUS_REQUESTED, Payout::STATUS_PROCESSING, Payout::STATUS_AWAITING_TRANSFER])
            ->sum('amount');

        return [
            'payee_type' => $payee->type,
            'payee_id' => $payee->id,
            'name' => $payee->name(),
            'currency' => $currency,
            'balance' => $this->ledger->balance($payee, $currency),
            'total_received' => bcadd((string) $totals->received, '0', 2),
            'pending_payouts' => bcadd((string) $inFlight, '0', 2),
            'total_paid_out' => bcsub(bcadd((string) $totals->paid_or_reserved, '0', 2), bcadd((string) $inFlight, '0', 2), 2),
            'minimum_payout' => (string) config('zakat.payouts.minimum_amount', '100.00'),
            'accounts' => PayoutAccountResource::collection(
                PayoutAccount::query()->forPayee($payee)->where('status', '!=', PayoutAccount::STATUS_DISABLED)->latest()->get()
            )->resolve(),
        ];
    }

    /**
     * Every payee that has ever received money, with its balance (admin view).
     *
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return LedgerEntry::query()
            ->select('country_code', 'payee_type', 'payee_id', 'currency', DB::raw('SUM(amount) AS balance'))
            ->groupBy('country_code', 'payee_type', 'payee_id', 'currency')
            ->orderByDesc('balance')
            ->get()
            ->map(function ($row) {
                $payee = new Payee($row->payee_type, $row->payee_id);

                return [
                    'country_code' => $row->country_code,
                    'payee_type' => $row->payee_type,
                    'payee_id' => $row->payee_id,
                    'name' => $payee->name(),
                    'currency' => $row->currency,
                    'balance' => bcadd((string) $row->balance, '0', 2),
                    'has_verified_account' => PayoutAccount::query()->forPayee($payee)
                        ->where('status', PayoutAccount::STATUS_VERIFIED)->exists(),
                ];
            })
            ->all();
    }
}
