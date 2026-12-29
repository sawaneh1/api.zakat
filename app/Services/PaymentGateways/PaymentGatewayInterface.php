<?php

namespace App\Services\PaymentGateways;

use App\Models\Donation;

/**
 * Contract every payment provider adapter implements. DonationService depends on
 * this interface only, so swapping a fake stub for real gateway credentials
 * never touches donation logic.
 */
interface PaymentGatewayInterface
{
    /** Initiate a charge for the given donation. */
    public function charge(Donation $donation): PaymentResult;

    /** Verify the outcome of a previously initiated charge by its reference. */
    public function verify(string $reference): PaymentResult;

    /**
     * Refund a completed charge in full. Returns the provider's refund id.
     * Throws PaymentGatewayException if the provider refuses.
     */
    public function refund(Donation $donation, string $reason): string;

    /** The payment_method key this adapter handles (e.g. "qmoney"). */
    public function method(): string;
}
