<?php

namespace App\Services\Payouts;

use App\Exceptions\InvalidPayoutException;
use App\Models\PayoutAccount;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\DB;

class PayoutAccountService
{
    public function __construct(private readonly AuditLogger $audit)
    {
    }

    /**
     * Add an account. It starts pending: no money moves to it until an admin
     * verifies it.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(Payee $payee, array $data, User $actor): PayoutAccount
    {
        if (! $payee->isManagedBy($actor)) {
            throw new AuthorizationException('You cannot manage payout accounts for this beneficiary.');
        }

        $account = PayoutAccount::create([
            'payee_type' => $payee->type,
            'payee_id' => $payee->id,
            'method' => $data['method'],
            'account_name' => $data['account_name'],
            'phone' => $data['method'] === PayoutAccount::METHOD_BANK ? null : $data['phone'],
            'bank_name' => $data['method'] === PayoutAccount::METHOD_BANK ? $data['bank_name'] : null,
            'account_number' => $data['method'] === PayoutAccount::METHOD_BANK ? $data['account_number'] : null,
            'status' => PayoutAccount::STATUS_PENDING,
            'is_default' => (bool) ($data['is_default'] ?? false),
            'created_by' => $actor->id,
        ]);

        $this->audit->log('payout_account.created', $account, actor: $actor, new: [
            'payee' => $payee->key(), 'method' => $account->method, 'destination' => $account->maskedDestination(),
        ]);

        return $account;
    }

    public function disable(PayoutAccount $account, User $actor): PayoutAccount
    {
        if (! $account->payee()->isManagedBy($actor)) {
            throw new AuthorizationException('You cannot manage this payout account.');
        }

        $account->update(['status' => PayoutAccount::STATUS_DISABLED, 'is_default' => false]);
        $this->audit->log('payout_account.disabled', $account, actor: $actor);

        return $account;
    }

    public function verify(PayoutAccount $account, User $admin): PayoutAccount
    {
        if ($account->status !== PayoutAccount::STATUS_PENDING) {
            throw new InvalidPayoutException('Only pending accounts can be verified.');
        }

        if ($account->created_by === $admin->id) {
            throw new InvalidPayoutException('A different person must verify an account than the one who added it.');
        }

        return DB::transaction(function () use ($account, $admin) {
            if ($account->is_default) {
                PayoutAccount::query()->forPayee($account->payee())->whereKeyNot($account->id)->update(['is_default' => false]);
            }

            $account->update([
                'status' => PayoutAccount::STATUS_VERIFIED,
                'verified_by' => $admin->id,
                'verified_at' => now(),
                'rejection_reason' => null,
            ]);
            $this->audit->log('payout_account.verified', $account, actor: $admin);

            return $account;
        });
    }

    public function reject(PayoutAccount $account, User $admin, string $reason): PayoutAccount
    {
        if ($account->status !== PayoutAccount::STATUS_PENDING) {
            throw new InvalidPayoutException('Only pending accounts can be rejected.');
        }

        $account->update(['status' => PayoutAccount::STATUS_REJECTED, 'rejection_reason' => $reason]);
        $this->audit->log('payout_account.rejected', $account, actor: $admin, new: ['reason' => $reason]);

        return $account;
    }
}
