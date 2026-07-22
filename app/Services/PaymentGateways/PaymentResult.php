<?php

namespace App\Services\PaymentGateways;

use App\Models\Donation;

/**
 * Immutable result returned by every payment gateway. `status` maps directly to
 * a Donation status value (completed / failed / pending) so DonationService can
 * apply it without knowing which provider produced it.
 */
readonly class PaymentResult
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function __construct(
        public bool $successful,
        public string $status,
        public ?string $reference = null,
        public array $meta = [],
    ) {
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function completed(string $reference, array $meta = []): self
    {
        return new self(true, Donation::STATUS_COMPLETED, $reference, $meta);
    }

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function failed(?string $reference = null, array $meta = []): self
    {
        return new self(false, Donation::STATUS_FAILED, $reference, $meta);
    }
}
