<?php

namespace App\Services\Payouts;

use App\Exceptions\InvalidPayoutException;
use App\Exceptions\PaymentGatewayException;
use App\Models\Payout;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

/**
 * Payout lifecycle with four-eyes control:
 *
 *   requested ──approve (different person)──▶ processing ──▶ completed | failed
 *            │                             └▶ awaiting_transfer ──mark-transferred──▶ completed
 *            └──reject──▶ rejected
 *
 * The amount is reserved (ledger debit) at request time, so a payee can never
 * request more than their balance across concurrent requests. Rejected and
 * failed payouts are credited back.
 */
class PayoutService
{
    public function __construct(
        private readonly LedgerService $ledger,
        private readonly PayoutDispatcher $dispatcher,
        private readonly AuditLogger $audit,
    ) {
    }

    public function request(Payee $payee, string $amount, User $requester, ?string $accountId = null, ?string $notes = null): Payout
    {
        if (! $payee->isManagedBy($requester)) {
            throw new AuthorizationException('You cannot request payouts for this beneficiary.');
        }

        $currency = (string) config('zakat.default_currency', 'GMD');
        $minimum = (string) config('zakat.payouts.minimum_amount', '100.00');

        if (bccomp($amount, $minimum, 2) < 0) {
            throw new InvalidPayoutException("The minimum payout is {$currency} {$minimum}.");
        }

        $account = $this->account($payee, $accountId);

        return DB::transaction(function () use ($payee, $amount, $requester, $account, $notes, $currency) {
            $this->ledger->lock($payee);

            $balance = $this->ledger->balance($payee, $currency);
            if (bccomp($amount, $balance, 2) > 0) {
                throw new InvalidPayoutException("Insufficient balance: {$currency} {$balance} available.");
            }

            $payout = Payout::create([
                'payee_type' => $payee->type,
                'payee_id' => $payee->id,
                'payout_account_id' => $account->id,
                'amount' => $amount,
                'currency' => $currency,
                'status' => Payout::STATUS_REQUESTED,
                'notes' => $notes,
                'requested_by' => $requester->id,
            ]);

            $this->ledger->debitPayout($payout);
            $this->audit->log('payout.requested', $payout, actor: $requester, new: [
                'amount' => $amount, 'payee' => $payee->key(), 'account' => $account->id,
            ]);

            return $payout;
        });
    }

    public function approve(Payout $payout, User $admin): Payout
    {
        if ($payout->status !== Payout::STATUS_REQUESTED) {
            throw new InvalidPayoutException('Only requested payouts can be approved.');
        }

        if ($payout->requested_by === $admin->id) {
            throw new InvalidPayoutException('A different person must approve a payout than the one who requested it.');
        }

        if ($payout->account->status !== PayoutAccount::STATUS_VERIFIED) {
            throw new InvalidPayoutException('The payout account is no longer verified.');
        }

        // Claim the payout first so two admins clicking at once can't send twice.
        $claimed = Payout::query()->whereKey($payout->id)
            ->where('status', Payout::STATUS_REQUESTED)
            ->update(['status' => Payout::STATUS_PROCESSING, 'approved_by' => $admin->id, 'approved_at' => now()]);

        if (! $claimed) {
            throw new InvalidPayoutException('This payout was already handled.');
        }

        $payout->refresh();

        try {
            $result = $this->dispatcher->dispatch($payout);
        } catch (PaymentGatewayException $e) {
            // Unclaim so it can be retried. (If Jokoor actually received the
            // request, the payout will show up on their dashboard — check
            // there before retrying.)
            $payout->update(['status' => Payout::STATUS_REQUESTED, 'approved_by' => null, 'approved_at' => null]);
            throw $e;
        }

        $payout->update([
            'provider' => $result['provider'],
            'provider_ref' => $result['provider_ref'],
        ]);

        $this->audit->log('payout.approved', $payout, actor: $admin, new: ['provider' => $result['provider']]);

        return $this->applyStatus($payout, $result['status'], actor: $admin);
    }

    public function reject(Payout $payout, User $admin, string $reason): Payout
    {
        return DB::transaction(function () use ($payout, $admin, $reason) {
            $fresh = Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if ($fresh->status !== Payout::STATUS_REQUESTED) {
                throw new InvalidPayoutException('Only requested payouts can be rejected.');
            }

            $fresh->update([
                'status' => Payout::STATUS_REJECTED,
                'rejected_by' => $admin->id,
                'failure_reason' => $reason,
            ]);
            $this->ledger->reversePayout($fresh, 'rejected');
            $this->audit->log('payout.rejected', $fresh, actor: $admin, new: ['reason' => $reason]);

            return $fresh;
        });
    }

    /** Staff confirm they made the bank transfer, quoting the bank's reference. */
    public function markTransferred(Payout $payout, User $admin, string $reference): Payout
    {
        if ($payout->status !== Payout::STATUS_AWAITING_TRANSFER) {
            throw new InvalidPayoutException('Only payouts awaiting a bank transfer can be marked as transferred.');
        }

        $payout->update(['provider_ref' => $reference]);

        return $this->applyStatus($payout, Payout::STATUS_COMPLETED, actor: $admin);
    }

    /** Re-check a Jokoor payout (used by the webhook and the admin "refresh"). */
    public function refresh(Payout $payout): Payout
    {
        if ($payout->status !== Payout::STATUS_PROCESSING || $payout->provider !== 'jokoor' || ! $payout->provider_ref) {
            return $payout;
        }

        return $this->applyStatus($payout, $this->dispatcher->status($payout));
    }

    /** Move to completed / failed exactly once; failures give the money back. */
    private function applyStatus(Payout $payout, string $status, ?User $actor = null): Payout
    {
        if (! in_array($status, [Payout::STATUS_COMPLETED, Payout::STATUS_FAILED, Payout::STATUS_AWAITING_TRANSFER], true)) {
            return $payout->fresh();
        }

        return DB::transaction(function () use ($payout, $status, $actor) {
            $fresh = Payout::query()->whereKey($payout->id)->lockForUpdate()->firstOrFail();

            if (in_array($fresh->status, [Payout::STATUS_COMPLETED, Payout::STATUS_FAILED, Payout::STATUS_REJECTED], true)) {
                return $fresh;
            }

            $fresh->update([
                'status' => $status,
                'completed_at' => $status === Payout::STATUS_COMPLETED ? now() : null,
            ]);

            if ($status === Payout::STATUS_FAILED) {
                $this->ledger->reversePayout($fresh, 'failed');
            }

            $this->audit->log('payout.'.$status, $fresh, actor: $actor, new: ['provider_ref' => $fresh->provider_ref]);

            return $fresh;
        });
    }

    private function account(Payee $payee, ?string $accountId): PayoutAccount
    {
        $query = PayoutAccount::query()->forPayee($payee)->where('status', PayoutAccount::STATUS_VERIFIED);

        $account = $accountId
            ? $query->whereKey($accountId)->first()
            : $query->orderByDesc('is_default')->orderByDesc('verified_at')->first();

        if (! $account) {
            throw new InvalidPayoutException('Add a payout account and wait for it to be verified before requesting a payout.');
        }

        return $account;
    }
}
