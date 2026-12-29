<?php

namespace App\Services\Payouts;

use App\Exceptions\InvalidDonationException;
use App\Models\Donation;
use App\Models\LedgerEntry;
use App\Models\Payout;
use App\Services\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The append-only money ledger. A payee's balance is the sum of its entries.
 * Every method here must be called inside the caller's DB transaction.
 */
class LedgerService
{
    public function __construct(
        private readonly BeneficiaryResolver $resolver,
        private readonly AuditLogger $audit,
    ) {
    }

    public function balance(Payee $payee, string $currency): string
    {
        $sum = LedgerEntry::query()
            ->where('payee_type', $payee->type)
            ->where('payee_id', $payee->id)
            ->where('currency', $currency)
            ->sum('amount');

        return bcadd((string) $sum, '0', 2);
    }

    /**
     * Serialise money movements for one payee (Postgres advisory lock held
     * until the surrounding transaction ends).
     */
    public function lock(Payee $payee): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['payee:'.$payee->key()]);
        }
    }

    /**
     * Credit each beneficiary with its net share (gross minus its pro-rata part
     * of the provider fee). Idempotent thanks to the ledger unique index.
     */
    public function creditDonation(Donation $donation): void
    {
        if (LedgerEntry::query()->where('donation_id', $donation->id)->where('type', LedgerEntry::TYPE_DONATION)->exists()) {
            return;
        }

        // Cash an organization took for itself is already in its hands. Crediting
        // it here would let it be paid out a second time from the online money.
        if ($donation->payment_method === 'cash' && $donation->recipient_type === Donation::RECIPIENT_ORGANIZATION) {
            return;
        }

        $shares = $this->resolver->allocate($donation);
        $gross = (string) $donation->amount;
        $fee = (string) $donation->provider_fee;
        $feeLeft = $fee;
        $keys = array_keys($shares);

        foreach ($keys as $i => $key) {
            ['payee' => $payee, 'amount' => $share] = $shares[$key];

            // Pro-rata fee; the last share absorbs rounding so totals match.
            $shareFee = $i === count($keys) - 1
                ? $feeLeft
                : bcdiv(bcmul($fee, $share, 6), $gross, 2);
            $feeLeft = bcsub($feeLeft, $shareFee, 2);
            $net = bcsub($share, $shareFee, 2);

            if (! $payee) {
                Log::error('Donation money could not be allocated to a beneficiary', [
                    'donation_id' => $donation->id, 'amount' => $net,
                ]);
                $this->audit->log('ledger.unallocated', $donation, new: ['amount' => $net]);

                continue;
            }

            LedgerEntry::create([
                'payee_type' => $payee->type,
                'payee_id' => $payee->id,
                'type' => LedgerEntry::TYPE_DONATION,
                'amount' => $net,
                'currency' => $donation->currency,
                'donation_id' => $donation->id,
                'description' => ucfirst($donation->donation_type).' donation',
            ]);
        }
    }

    /**
     * Reverse a donation's credits for a refund. Refuses if any beneficiary
     * has already been paid that money out (it is no longer ours to return).
     */
    public function reverseDonation(Donation $donation): void
    {
        $credits = LedgerEntry::query()
            ->where('donation_id', $donation->id)
            ->where('type', LedgerEntry::TYPE_DONATION)
            ->get();

        foreach ($credits as $credit) {
            $payee = new Payee($credit->payee_type, $credit->payee_id);
            $this->lock($payee);

            if (bccomp($this->balance($payee, $credit->currency), (string) $credit->amount, 2) < 0) {
                throw new InvalidDonationException(
                    'This donation has already been paid out to '.$payee->name().' and can no longer be refunded.'
                );
            }
        }

        foreach ($credits as $credit) {
            LedgerEntry::create([
                'payee_type' => $credit->payee_type,
                'payee_id' => $credit->payee_id,
                'type' => LedgerEntry::TYPE_REFUND,
                'amount' => bcmul((string) $credit->amount, '-1', 2),
                'currency' => $credit->currency,
                'donation_id' => $donation->id,
                'description' => 'Donation refunded',
            ]);
        }
    }

    /** Reserve the payout amount (debit) when it is requested. */
    public function debitPayout(Payout $payout): void
    {
        LedgerEntry::create([
            'payee_type' => $payout->payee_type,
            'payee_id' => $payout->payee_id,
            'type' => LedgerEntry::TYPE_PAYOUT,
            'amount' => bcmul((string) $payout->amount, '-1', 2),
            'currency' => $payout->currency,
            'payout_id' => $payout->id,
            'description' => 'Payout',
        ]);
    }

    /** Give the money back when a payout is rejected or fails. */
    public function reversePayout(Payout $payout, string $why): void
    {
        LedgerEntry::query()->firstOrCreate(
            ['type' => LedgerEntry::TYPE_PAYOUT_REVERSAL, 'payout_id' => $payout->id],
            [
                'payee_type' => $payout->payee_type,
                'payee_id' => $payout->payee_id,
                'amount' => (string) $payout->amount,
                'currency' => $payout->currency,
                'description' => 'Payout '.$why,
            ],
        );
    }
}
